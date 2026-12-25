<?php

declare(strict_types=1);

namespace Phil\HelpdeskBundle\Tests\Unit\Application;

use Phil\ConversationBundle\Application\Event\MessageSent;
use Phil\ConversationBundle\Domain\Exception\WritingRefused;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\HelpdeskBundle\Application\Helpdesk;
use Phil\HelpdeskBundle\Domain\Exception\TicketNotFound;
use Phil\HelpdeskBundle\Domain\Exception\TransitionRefused;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Infrastructure\Conversation\ClosedRequestGuard;
use Phil\HelpdeskBundle\Infrastructure\Conversation\FollowMessages;
use Phil\HelpdeskBundle\Tests\Unit\Fixture\Desk;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The messages of a request written outside the help desk, and what happens to the request while one is written.
 */
#[CoversClass(Helpdesk::class)]
#[CoversClass(ClosedRequestGuard::class)]
#[CoversClass(FollowMessages::class)]
final class MessagesOfARequestTest extends TestCase
{
    public function testTheRequestersMessageBringsTheRequestBackWhereverItIsWritten(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Which invoice?');
        $desk->clock->modify('+1 minute');

        $desk->conversations->reply($id, Desk::id('ada'), 'The one of March.');
        self::assertSame([Status::Open, '2026-11-13T10:01:00+00:00'], $this->state($desk, $id));

        $desk->helpdesk->apply($id, 'resolve');
        $desk->conversations->reply($id, Desk::id('ada'), 'Not yet.');
        self::assertSame(['wait', 'answer', 'resolve', 'answer'], $desk->events->transitions);
    }

    public function testAnyoneElsesMessageOnlyNotesTheChange(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Which invoice?');
        $desk->clock->modify('+1 minute');

        $desk->conversations->reply($id, Desk::id('agent-1'), 'The one of March?');

        self::assertSame([Status::Waiting, '2026-11-13T10:01:00+00:00'], $this->state($desk, $id));
    }

    public function testAClosedRequestIsClosedEverywhere(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->helpdesk->withdraw($id, Desk::id('ada'));
        $desk->clock->modify('+1 minute');

        try {
            $desk->conversations->reply($id, Desk::id('ada'), 'One more thing');
            self::fail('The conversation of a closed request took a message.');
        } catch (WritingRefused $writingRefused) {
            self::assertSame('This conversation takes no more messages.', $writingRefused->getMessage());
        }

        self::assertCount(1, $desk->conversations->messages($id, 5));
        $desk->helpdesk->follow($id, Desk::id('ada'));
        self::assertSame([Status::Closed, '2026-11-13T10:00:00+00:00'], $this->state($desk, $id), 'a message kept as it was closed changes nothing');
    }

    public function testAConversationThatIsNoRequestIsLeftAlone(): void
    {
        $desk = new Desk();
        $chat = $desk->conversations->startOpen(Desk::id('visitor-1'), null, 'Hello');
        $desk->conversations->reply($chat->id, Desk::id('visitor-1'), 'Anyone?');

        self::assertNull($desk->tickets->find($chat->id));
        self::assertCount(2, $desk->conversations->messages($chat->id, 5));

        $desk->racing(static fn (): never => self::fail('A conversation that is no request was locked.'))->follow($chat->id, Desk::id('visitor-1'));
    }

    #[TestWith([true])]
    #[TestWith([false])]
    public function testAnAnswerChangesTheRequestOnceFollowedOrNot(bool $followed): void
    {
        $desk = new Desk(followed: $followed);
        $id = $desk->open();
        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Which invoice?');
        $desk->clock->modify('+1 minute');

        $desk->helpdesk->answer($id, Desk::id('ada'), 'The one of March.');

        self::assertSame(['wait', 'answer'], $desk->events->transitions);
        self::assertSame([Status::Open, '2026-11-13T10:01:00+00:00'], $this->state($desk, $id));
    }

    public function testARequestClosedWhileAMessageIsWrittenStaysClosed(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->dispatcher->addListener(MessageSent::class, static function () use ($desk, $id): void {
            $desk->helpdesk->withdraw($id, Desk::id('ada'));
        }, 100);

        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Looking into it.');

        self::assertSame(Status::Closed, $desk->tickets->find($id)?->status());
        self::assertSame(['close'], $desk->events->transitions);
    }

    public function testARequestClosedRightBeforeAMessageRefusesIt(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $helpdesk = $desk->racing(static function () use ($desk, $id): void {
            $desk->helpdesk->withdraw($id, Desk::id('ada'));
        }, true);

        try {
            $helpdesk->reply($id, Desk::id('agent-1'), 'Looking into it.');
            self::fail('A closed request took a message.');
        } catch (TransitionRefused $transitionRefused) {
            self::assertSame('A request that is closed cannot be changed by "wait".', $transitionRefused->getMessage());
            self::assertInstanceOf(WritingRefused::class, $transitionRefused->getPrevious());
        }

        self::assertCount(1, $desk->conversations->messages($id, 5));
    }

    public function testARequesterForgottenWhileAMessageIsWrittenStaysForgotten(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->dispatcher->addListener(MessageSent::class, static function () use ($desk): void {
            $desk->tickets->forget(Desk::id('ada'));
        }, 100);

        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Looking into it.');

        self::assertNull($desk->connection->fetchOne('SELECT requester FROM phil_helpdesk_ticket'));
        self::assertSame('agent-1', $desk->tickets->find($id)?->assignee()?->value);
    }

    public function testOnlyTheRequesterWithdrawsARequest(): void
    {
        $desk = new Desk();
        $id = $desk->open();

        foreach ([[$id, 'bob'], [ConversationId::generate(), 'ada']] as [$request, $who]) {
            try {
                $desk->helpdesk->withdraw($request, Desk::id($who));
                self::fail('Someone withdrew a request that is not theirs.');
            } catch (TicketNotFound $ticketNotFound) {
                self::assertSame('No request "'.$request->value.'" for you.', $ticketNotFound->getMessage());
            }
        }

        self::assertSame(Status::New, $desk->tickets->find($id)?->status());
    }

    public function testTheRequesterAnswersInADirectConversationTakenAsARequest(): void
    {
        $desk = new Desk();
        $direct = $desk->conversations->startDirect(Desk::id('ada'), Desk::id('host'), 'Hello');
        $desk->helpdesk->adopt($direct->id, Desk::id('ada'), Desk::queue('billing'));

        $desk->helpdesk->answer($direct->id, Desk::id('ada'), 'Anyone?');

        self::assertCount(2, $desk->conversations->messages($direct->id, 5));
    }

    public function testAnAnswerAClosedRequestRefusesBringsNobodyIn(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->helpdesk->apply($id, 'close');
        $desk->conversations->leave($id, Desk::id('ada'));

        foreach ([
            static fn (): object => $desk->helpdesk->answer($id, Desk::id('ada'), 'One more thing.'),
            static fn (): object => $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Anything else?'),
        ] as $call) {
            try {
                $call();
                self::fail('A closed request took a message.');
            } catch (TransitionRefused) {
            }
        }

        self::assertSame([], $desk->participants($id));
        self::assertSame([], $desk->tickets->agents($id));
    }

    public function testARequesterWhoLeftComesBackByAnswering(): void
    {
        $desk = new Desk();
        $id = $desk->open();
        $desk->helpdesk->reply($id, Desk::id('agent-1'), 'Which invoice?');
        $desk->conversations->leave($id, Desk::id('ada'));

        $desk->helpdesk->answer($id, Desk::id('ada'), 'The one of March.');

        self::assertSame(['ada', 'agent-1'], $desk->participants($id));
        self::assertCount(3, $desk->conversations->messages($id, 5));
        self::assertSame(Status::Open, $desk->tickets->find($id)?->status());
    }

    /**
     * @return array{?Status, ?string}
     */
    private function state(Desk $desk, ConversationId $id): array
    {
        $ticket = $desk->tickets->find($id);

        return [$ticket?->status(), $ticket?->updatedAt()->format(\DATE_ATOM)];
    }
}
