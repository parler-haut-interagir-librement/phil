<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware as LoggingMiddleware;
use Phil\ConversationBundle\Domain\Exception\NotAParticipant;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\HelpdeskBundle\Application\Event\TicketOpened;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\Exception\InvalidQueue;
use Phil\HelpdeskBundle\Domain\Exception\TicketNotFound;
use Phil\HelpdeskBundle\Domain\Exception\TransitionRefused;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Domain\ValueObject\MessageId;
use Phil\HelpdeskBundle\Infrastructure\Doctrine\DbalMailThreadRepository;
use Phil\HelpdeskBundle\Tests\Unit\Fixture\Desk;
use Phil\HelpdeskBundle\Tests\Unit\Fixture\RecordingSql;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A conversation started elsewhere taken as a request, and the emails of a request found by `In-Reply-To` or
 * `References` (VA22).
 */
#[CoversClass(Helpdesk::class)]
#[CoversClass(DbalMailThreadRepository::class)]
#[CoversClass(MessageId::class)]
final class AdoptionAndMailTest extends TestCase
{
    public function testAConversationStartedElsewhereBecomesARequestWithoutACopy(): void
    {
        $desk = new Desk();
        $chat = $desk->conversations->startOpen(Desk::id('visitor-1'), null, 'Are you open on Sunday?');
        $desk->clock->modify('+5 minutes');

        $ticket = $desk->helpdesk->adopt($chat->id, Desk::id('visitor-1'), Desk::queue('billing'));

        self::assertSame([Status::New, 'billing', 'visitor-1', null], [$ticket->status(), $ticket->queue()->value, $ticket->requester()?->value, $ticket->assignee()]);
        self::assertSame($chat->id->value, $ticket->conversation->value);
        self::assertSame('2026-11-13T10:05:00+00:00', $ticket->openedAt->format(\DATE_ATOM));
        self::assertEquals($ticket, $desk->tickets->find($chat->id));
        self::assertSame(['Are you open on Sunday?'], array_map(static fn (Message $message): ?string => $message->body, $desk->conversations->messages($chat->id, 10)));

        $opened = $desk->events->of(TicketOpened::class);
        self::assertCount(1, $opened);
        self::assertSame([$chat->id->value, 'billing', 'visitor-1'], [$opened[0]->conversation, $opened[0]->queue, $opened[0]->requester]);

        $desk->helpdesk->reply($chat->id, Desk::id('agent-1'), 'Yes, from noon.');
        self::assertSame(['Are you open on Sunday?', 'Yes, from noon.'], array_map(static fn (Message $message): ?string => $message->body, $desk->conversations->thread($chat->id, Desk::id('visitor-1'))));
    }

    public function testAConversationIsAdoptedOnce(): void
    {
        $desk = new Desk(['billing', 'tech']);
        $chat = $desk->conversations->startOpen(Desk::id('visitor-1'), null, 'Hello');
        $first = $desk->helpdesk->adopt($chat->id, Desk::id('visitor-1'), Desk::queue('billing'));
        $desk->clock->modify('+1 minute');

        $again = $desk->helpdesk->adopt($chat->id, Desk::id('visitor-1'), Desk::queue('tech'));

        self::assertEquals($first, $again);
        self::assertSame('billing', $desk->tickets->find($chat->id)?->queue()->value);
        self::assertCount(1, $desk->events->of(TicketOpened::class));
    }

    public function testOnlyAParticipantsConversationIsAdoptedInADeclaredQueue(): void
    {
        $desk = new Desk();
        $chat = $desk->conversations->startOpen(Desk::id('visitor-1'), null, 'Hello');

        foreach ([[$chat->id, 'mallory'], [ConversationId::generate(), 'visitor-1']] as [$id, $who]) {
            try {
                $desk->helpdesk->adopt($id, Desk::id($who), Desk::queue('billing'));
                self::fail('A conversation was adopted for someone outside it.');
            } catch (NotAParticipant) {
            }
        }

        $desk->helpdesk->adopt($chat->id, Desk::id('visitor-1'), Desk::queue('billing'));

        try {
            $desk->helpdesk->adopt($chat->id, Desk::id('mallory'), Desk::queue('billing'));
            self::fail('An adopted request was handed to someone outside its conversation.');
        } catch (NotAParticipant) {
        }

        $other = $desk->conversations->startOpen(Desk::id('visitor-2'), null, 'Hello');

        try {
            $desk->helpdesk->adopt($other->id, Desk::id('visitor-2'), Desk::queue('sales'));
            self::fail('A conversation was adopted in an undeclared queue.');
        } catch (InvalidQueue) {
        }

        self::assertNull($desk->tickets->find($other->id));
        self::assertCount(1, $desk->events->of(TicketOpened::class));
    }

    public function testAReplyFindsItsRequestByInReplyToThenByTheLatestReference(): void
    {
        $desk = new Desk();
        $first = $desk->open('ada');
        $second = $desk->open('ada');
        $desk->helpdesk->noteMail($first, '<Sent-1@desk.example>');
        $desk->helpdesk->noteMail($second, 'sent-2@desk.example');

        self::assertSame($first->value, $desk->helpdesk->ofMail('<sent-1@DESK.example>')?->conversation->value, 'brackets and case aside');
        self::assertSame($second->value, $desk->helpdesk->ofMail('<sent-2@desk.example>', ['sent-1@desk.example'])?->conversation->value, 'In-Reply-To first');
        self::assertSame($second->value, $desk->helpdesk->ofMail(null, ['sent-1@desk.example', 'sent-2@desk.example', 'other@mail.example'])?->conversation->value, 'the latest reference known');
        self::assertSame($first->value, $desk->helpdesk->ofMail('unknown@mail.example', ['sent-1@desk.example'])?->conversation->value, 'References when In-Reply-To names no request');
        self::assertNull($desk->helpdesk->ofMail('unknown@mail.example', ['other@mail.example']));
        self::assertNull($desk->helpdesk->ofMail(null));
        self::assertNull($desk->helpdesk->ofMail('<>', ['', 'a b@mail.example']), 'no identifier a server could have written');
    }

    public function testOnlyTheLatestHundredReferencesAreRead(): void
    {
        $desk = new Desk();
        $request = $desk->open('ada');
        $desk->helpdesk->noteMail($request, 'sent-1@desk.example');
        $references = array_map(static fn (int $n): string => \sprintf('later-%d@mail.example', $n), range(1, Helpdesk::MAX_REFERENCES));

        self::assertSame($request->value, $desk->helpdesk->ofMail(null, ['sent-1@desk.example', ...\array_slice($references, 1)])?->conversation->value);
        self::assertNull($desk->helpdesk->ofMail(null, ['sent-1@desk.example', ...$references]), 'the reference before the latest hundred is not read');
    }

    public function testAMailKeepsItsFirstRequest(): void
    {
        $desk = new Desk();
        $first = $desk->open('ada');
        $second = $desk->open('bob');
        $desk->helpdesk->noteMail($first, 'sent-1@desk.example');
        $desk->clock->modify('+1 minute');
        $desk->helpdesk->noteMail($second, 'SENT-1@desk.example');
        $desk->helpdesk->noteMail($second, 'not an identifier');

        self::assertSame($first->value, $desk->helpdesk->ofMail('sent-1@desk.example')?->conversation->value);
        self::assertSame([['sent-1@desk.example', $first->value, '2026-11-13 10:00:00']], $desk->connection->fetchAllNumeric('SELECT message_id, conversation_id, noted_at FROM phil_helpdesk_mail'));

        $this->expectException(TicketNotFound::class);

        $desk->helpdesk->noteMail(ConversationId::generate(), 'sent-2@desk.example');
    }

    public function testTheRequesterAnswersByMailOnce(): void
    {
        $desk = new Desk();
        $request = $desk->open('ada');
        $desk->helpdesk->reply($request, Desk::id('agent-1'), 'Which invoice?');
        $desk->helpdesk->noteMail($request, 'reply-1@desk.example');
        $desk->clock->modify('+1 minute');

        $answered = $desk->helpdesk->answerByMail(Desk::id('ada'), 'The one of March.', '<answer-1@mail.example>', '<reply-1@desk.example>', ['reply-1@desk.example']);

        self::assertSame($request->value, $answered?->conversation->value);
        self::assertSame(Status::Open, $answered->status(), 'the answer brings the request back to the agents');
        self::assertSame('2026-11-13T10:01:00+00:00', $answered->updatedAt()->format(\DATE_ATOM));
        self::assertSame(['My invoice is wrong', 'Which invoice?', 'The one of March.'], $this->bodies($desk, $request));
        self::assertSame($request->value, $desk->helpdesk->ofMail('answer-1@mail.example')?->conversation->value, 'the answer is noted');

        $again = $desk->helpdesk->answerByMail(Desk::id('ada'), 'The one of March.', 'answer-1@mail.example', 'reply-1@desk.example');
        self::assertSame($request->value, $again?->conversation->value);
        self::assertCount(3, $desk->conversations->messages($request, 10), 'a mail handed twice is answered once');

        $desk->helpdesk->answerByMail(Desk::id('ada'), 'And April.', null, 'reply-1@desk.example');
        self::assertCount(4, $desk->conversations->thread($request, Desk::id('ada')), 'a mail without identifier is answered, and not noted');
    }

    public function testAMailThatRepliesToNoRequestIsLeftToTheApplication(): void
    {
        $desk = new Desk();
        $desk->open('ada');

        self::assertNull($desk->helpdesk->answerByMail(Desk::id('ada'), 'Hello', 'new-1@mail.example', null));
        self::assertNull($desk->helpdesk->ofMail('new-1@mail.example'), 'nothing is noted');
    }

    public function testOnlyTheRequesterAnswersByMailAnOpenRequest(): void
    {
        $desk = new Desk();
        $request = $desk->open('ada');
        $desk->helpdesk->noteMail($request, 'reply-1@desk.example');

        try {
            $desk->helpdesk->answerByMail(Desk::id('mallory'), 'Hi', 'forged-1@mail.example', 'reply-1@desk.example');
            self::fail('Someone else answered the request by mail.');
        } catch (TicketNotFound) {
        }

        self::assertNull($desk->helpdesk->ofMail('forged-1@mail.example'));
        $desk->helpdesk->noteMail($request, 'answer-1@mail.example');

        try {
            $desk->helpdesk->answerByMail(Desk::id('mallory'), 'Hi', 'answer-1@mail.example', null);
            self::fail("A mail noted already was taken as someone else's answer.");
        } catch (TicketNotFound) {
        }

        $desk->helpdesk->withdraw($request, Desk::id('ada'));

        try {
            $desk->helpdesk->answerByMail(Desk::id('ada'), 'Still there?', 'answer-2@mail.example', 'reply-1@desk.example');
            self::fail('A closed request took an answer by mail.');
        } catch (TransitionRefused) {
        }

        self::assertNull($desk->helpdesk->ofMail('answer-2@mail.example'));
        self::assertCount(1, $this->bodies($desk, $request));
    }

    public function testWithoutTheStoreOfTheMailsNoMailIsThreaded(): void
    {
        $desk = new Desk();
        $helpdesk = new Helpdesk($desk->tickets, $desk->conversations, $desk->queues, $desk->access, $desk->clock);
        $request = $desk->open('ada');

        $helpdesk->noteMail($request, 'sent-1@desk.example');

        self::assertNull($helpdesk->ofMail('sent-1@desk.example'));
        self::assertSame([], $desk->connection->fetchAllNumeric('SELECT message_id FROM phil_helpdesk_mail'));
    }

    public function testAMailNotedAlreadyAndAnEmptyLookupWriteAndAskNothing(): void
    {
        $sql = new RecordingSql();
        $configuration = new Configuration();
        $configuration->setMiddlewares([new LoggingMiddleware($sql)]);

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration);
        Desk::create($connection);
        $mails = new DbalMailThreadRepository($connection);
        $request = ConversationId::generate();
        $mail = MessageId::fromHeader('sent-1@desk.example');
        self::assertInstanceOf(MessageId::class, $mail);
        $mails->note($mail, $request, new DateTimeImmutable('2026-11-13 10:00:00 UTC'));
        $sql->statements = [];

        $mails->note($mail, ConversationId::generate(), new DateTimeImmutable('2026-11-13 10:01:00 UTC'));
        self::assertNull($mails->find([]));

        self::assertSame(['SELECT 1 FROM phil_helpdesk_mail WHERE message_id = ?'], $sql->statements, 'one read, no insert the key would refuse, no lookup of nothing');
        self::assertSame($request->value, $mails->find([$mail])?->value);
    }

    public function testNothingNeedsADispatcherToAdopt(): void
    {
        $desk = new Desk();
        $helpdesk = new Helpdesk($desk->tickets, $desk->conversations, $desk->queues, $desk->access, $desk->clock);
        $chat = $desk->conversations->startOpen(Desk::id('visitor-1'), null, 'Hello');

        self::assertSame('visitor-1', $helpdesk->adopt($chat->id, Desk::id('visitor-1'), Desk::queue('billing'))->requester()?->value);
    }

    /**
     * @return list<?string>
     */
    private function bodies(Desk $desk, ConversationId $id): array
    {
        return array_map(static fn (Message $message): ?string => $message->body, $desk->conversations->messages($id, 10));
    }
}
