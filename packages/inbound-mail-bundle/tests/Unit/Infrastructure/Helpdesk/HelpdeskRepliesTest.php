<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Infrastructure\Helpdesk;

use DateInterval;
use Phil\ConversationBundle\Application\Event\MessageSent;
use Phil\ConversationBundle\Domain\Model\Message;
use Phil\ConversationBundle\Domain\ValueObject\ConversationId;
use Phil\ConversationBundle\Domain\ValueObject\ParticipantId;
use Phil\HelpdeskBundle\Application\Event\TicketOpened;
use Phil\HelpdeskBundle\Domain\Model\Ticket;
use Phil\HelpdeskBundle\Domain\Ticket\Status;
use Phil\HelpdeskBundle\Domain\ValueObject\QueueName;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Application\ScreeningPolicy;
use Phil\InboundMailBundle\Domain\Reason;
use Phil\InboundMailBundle\Domain\ReplyAddresses;
use Phil\InboundMailBundle\Domain\Routing\Route;
use Phil\InboundMailBundle\Domain\Routing\Router;
use Phil\InboundMailBundle\Infrastructure\Helpdesk\HelpdeskReplies;
use Phil\InboundMailBundle\Infrastructure\Helpdesk\RequestFoundBySubject;
use Phil\InboundMailBundle\Infrastructure\Memory\InMemoryRawMessageStore;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Desk;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Dispatcher;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Handlers;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Mail;
use Phil\MimeReader\MimeReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\EventDispatcher\EventDispatcher;

#[CoversClass(HelpdeskReplies::class)]
#[CoversClass(RequestFoundBySubject::class)]
final class HelpdeskRepliesTest extends TestCase
{
    private const string SECRET = 'a secret of thirty-two bytes!!!!';

    private Desk $desk;

    private Dispatcher $dispatcher;

    private InMemoryRawMessageStore $store;

    protected function setUp(): void
    {
        $this->desk = new Desk();
        $this->dispatcher = new Dispatcher();
        $this->store = new InMemoryRawMessageStore();
    }

    public function testAMailThatAnswersNothingOpensARequest(): void
    {
        $this->receive(Mail::raw(['Subject' => 'My invoice'], "It is wrong.\r\n\r\n-- \r\nAda\r\n"));

        $tickets = $this->requests('ada');
        self::assertCount(1, $tickets);
        self::assertSame(['support', 'My invoice'], [$tickets[0]->queue()->value, $this->desk->conversations->conversation($tickets[0]->conversation)?->subject()]);
        self::assertSame(['It is wrong.'], $this->bodies($tickets[0]->conversation));
        self::assertSame($tickets[0]->conversation->value, $this->desk->helpdesk->ofMail('m1@example.org')?->conversation->value, 'its mail is noted');

        $this->receive(Mail::raw(['Subject' => 'My invoice'], "It is wrong.\r\n"));
        self::assertCount(1, $this->requests('ada'), 'a mail handed twice is filed once');
    }

    public function testAReplyThatOpenedARequestIsNotTakenForAnAnswerToItself(): void
    {
        $mail = Mail::raw(['Subject' => 'Re: My invoice'], "It is wrong.\r\n");
        $this->receive($mail);
        $this->store = new InMemoryRawMessageStore();

        $this->receive($mail);

        $requests = $this->requests('ada');
        self::assertCount(1, $requests);
        self::assertSame(['It is wrong.'], $this->bodies($requests[0]->conversation));
        self::assertSame([], $this->dispatcher->events);
    }

    public function testAMailNotedForSomeoneElsesRequestIsFiledNowhere(): void
    {
        $id = $this->open('ada', 'Invoice');
        $this->desk->helpdesk->noteMail($id, '<m1@example.org>');

        $this->receive(Mail::raw(['From' => 'Bob <bob@example.org>', 'Message-ID' => '<m1@example.org>'], "It is mine.\r\n"));

        self::assertSame(['Please help'], $this->bodies($id));
        self::assertSame([], $this->requests('bob'));
    }

    public function testAReplyFindsItsRequestByItsHeaders(): void
    {
        $id = $this->open('ada', 'Invoice');
        $this->desk->helpdesk->noteMail($id, '<sent-1@example.com>');

        $this->receive(Mail::raw(['Message-ID' => '<r1@example.org>', 'Subject' => 'Something else', 'In-Reply-To' => '<sent-1@example.com>'], "Thanks.\r\n"));

        self::assertSame(['Please help', 'Thanks.'], $this->bodies($id));
        self::assertCount(1, $this->requests('ada'));
        self::assertSame([], $this->dispatcher->events);
    }

    public function testAReplyToASignedAddressFindsItsRequest(): void
    {
        $id = $this->open('ada', 'Invoice');
        $replyTo = new ReplyAddresses(self::SECRET)->for('support@example.com', $id->value);

        $this->receive(Mail::raw(['Message-ID' => '<r2@example.org>', 'To' => $replyTo, 'Subject' => 'Unrelated'], "By the token.\r\n"));
        self::assertSame(['Please help', 'By the token.'], $this->bodies($id));
        self::assertSame($id->value, $this->desk->helpdesk->ofMail('r2@example.org')?->conversation->value);

        $this->receive(Mail::raw(['Message-ID' => '<r3@example.org>', 'To' => new ReplyAddresses(self::SECRET)->for('support@example.com', 'not-a-uuid')], "Another.\r\n"));
        self::assertCount(2, $this->requests('ada'), 'a thread that is no request opens one');

        $this->store = new InMemoryRawMessageStore();
        $this->receive(Mail::raw(['Message-ID' => '<r2@example.org>', 'To' => $replyTo, 'Subject' => 'Unrelated'], "By the token.\r\n"));
        self::assertSame(['Please help', 'By the token.'], $this->bodies($id), 'a mail handed again, past the store, is filed once');
    }

    public function testAReplyToASignedAddressIsFiledOnceWithoutItsIdentifier(): void
    {
        $id = $this->open('ada', 'Invoice');
        $replyTo = new ReplyAddresses(self::SECRET)->for('support@example.com', $id->value);

        $this->receive(Mail::raw(['Message-ID' => '', 'To' => $replyTo, 'Subject' => 'Re: Invoice'], "By the token alone.\r\n"));

        self::assertSame(['Please help', 'By the token alone.'], $this->bodies($id), 'not by its subject too');
        self::assertSame([], $this->dispatcher->events);
        self::assertCount(1, $this->requests('ada'));
    }

    /**
     * @param array<string, string> $headers
     */
    #[TestWith([['Subject' => 'Something else', 'In-Reply-To' => '<sent-1@example.com>']])]
    #[TestWith([['Subject' => 'Re: Invoice', 'In-Reply-To' => '<sent-1@example.com>']])]
    #[TestWith([['Subject' => 'Re: Invoice']])]
    public function testAnAnswerWithoutItsIdentifierIsFiledOnceAndOpensNothing(array $headers): void
    {
        $id = $this->open('ada', 'Invoice');
        $this->desk->helpdesk->noteMail($id, '<sent-1@example.com>');

        $this->receive(Mail::raw(['Message-ID' => ''] + $headers, "Thanks.\r\n"));

        self::assertSame(['Please help', 'Thanks.'], $this->bodies($id));
        self::assertCount(1, $this->requests('ada'));
    }

    public function testAReplyWithoutItsHeadersIsProbablyFiledByItsSubject(): void
    {
        $older = $this->open('ada', 'Invoice');
        $this->desk->clock->modify('+1 day');
        $latest = $this->open('ada', 'Invoice');
        $this->open('ada', 'Delivery');
        $this->desk->clock->modify('+1 day');

        $this->receive(Mail::raw(['Subject' => 'RE: TR : invoice'], "Here it is.\r\n"));

        self::assertSame(['Please help', 'Here it is.'], $this->bodies($latest), 'the latest request of that subject');
        self::assertSame(['Please help'], $this->bodies($older));
        self::assertCount(1, $this->dispatcher->events);
        self::assertInstanceOf(RequestFoundBySubject::class, $this->dispatcher->events[0]);
        self::assertSame($latest->value, $this->dispatcher->events[0]->conversation);
        self::assertSame($latest->value, $this->desk->helpdesk->ofMail('m1@example.org')?->conversation->value);
        self::assertCount(3, $this->requests('ada'), 'none opened');

        $this->receiver(new HelpdeskReplies($this->desk->helpdesk, $this->desk->conversations, $this->desk, QueueName::fromString('support'), $this->desk->clock))->receive(Mail::raw(['Subject' => 'Re: Delivery', 'Message-ID' => '<d@x>'], "Without a dispatcher.\r\n"), []);
        self::assertCount(3, $this->requests('ada'), 'filed without announcing it');
    }

    public function testARequestWhoseConversationIsGoneIsNotFoundBySubject(): void
    {
        $id = $this->open('ada', 'Invoice');
        $handler = new HelpdeskReplies($this->desk->helpdesk, new Desk()->conversations, $this->desk, QueueName::fromString('support'), $this->desk->clock);

        $this->receiver($handler)->receive(Mail::raw(['Subject' => 'Re: Invoice'], "Where is it?\r\n"), []);

        self::assertSame(['Please help'], $this->bodies($id));
        self::assertCount(2, $this->requests('ada'));
    }

    public function testTheSubjectFindsOnlyARecentOpenRequestOfTheSameRequester(): void
    {
        $this->open('bob', 'Invoice');
        $old = $this->open('ada', 'Invoice');
        $this->desk->clock->modify('+91 days');
        $this->receive(Mail::raw(['Subject' => 'Re: Invoice'], "Too late.\r\n"));
        self::assertSame(['Please help'], $this->bodies($old));
        self::assertCount(2, $this->requests('ada'), 'outside the window, a request is opened');

        $desk = new Desk();
        $this->desk = $desk;
        $closed = $this->open('ada', 'Invoice');
        $this->close($closed);
        $this->receive(Mail::raw(['Subject' => 'Re: Invoice', 'Message-ID' => '<c@x>'], "Closed.\r\n"));
        self::assertCount(2, $this->requests('ada'), 'a closed request is not answered');

        $this->desk = new Desk();
        $kept = $this->open('ada', 'Invoice');
        $this->receive(Mail::raw(['Subject' => 'Re: Invoice', 'Message-ID' => '<w@x>'], "No window.\r\n"), null);
        self::assertSame(['Please help'], $this->bodies($kept));
        self::assertCount(2, $this->requests('ada'), 'without a window, never by subject');

        $this->desk = new Desk();
        $this->open('ada', '');
        $this->receive(Mail::raw(['Subject' => 'Re:', 'Message-ID' => '<e@x>'], "Empty.\r\n"));
        self::assertCount(2, $this->requests('ada'), 'an empty subject names no request');
    }

    public function testTheWindowIsInclusive(): void
    {
        $id = $this->open('ada', 'Invoice');
        $this->desk->clock->modify('+90 days');

        $this->receive(Mail::raw(['Subject' => 'Re: Invoice'], "Just in time.\r\n"));

        self::assertSame(['Please help', 'Just in time.'], $this->bodies($id));
    }

    /**
     * @param array<string, string> $headers what finds the request; the signed address is added for `To`
     */
    #[TestWith([['In-Reply-To' => '<sent-1@example.com>', 'Subject' => 'Unrelated']], 'by its headers')]
    #[TestWith([['To' => '', 'Subject' => 'Unrelated']], 'by its signed address')]
    #[TestWith([['Subject' => 'Re: Invoice']], 'by its subject')]
    public function testAReplyThatFailedIsFiledOnceWhenItComesBack(array $headers): void
    {
        $dispatcher = new EventDispatcher();
        $this->desk = new Desk(dispatcher: $dispatcher);
        $id = $this->open('ada', 'Invoice');
        $this->desk->helpdesk->noteMail($id, '<sent-1@example.com>');

        if (isset($headers['To'])) {
            $headers['To'] = new ReplyAddresses(self::SECRET)->for('support@example.com', $id->value);
        }

        $this->failThenHandAgain($dispatcher, MessageSent::class, Mail::raw($headers + ['Message-ID' => '<r1@example.org>'], "Here it is.\r\n"));

        self::assertSame(['Please help', 'Here it is.'], $this->bodies($id));
        self::assertCount(1, $this->requests('ada'));
        self::assertSame($id->value, $this->desk->helpdesk->ofMail('r1@example.org')?->conversation->value);
    }

    public function testARequestThatFailedToOpenIsOpenedOnceWhenItsMailComesBack(): void
    {
        $dispatcher = new EventDispatcher();
        $this->desk = new Desk(dispatcher: $dispatcher);

        $this->failThenHandAgain($dispatcher, TicketOpened::class, Mail::raw(['Subject' => 'My invoice'], "It is wrong.\r\n"));

        self::assertCount(1, $this->requests('ada'));
        self::assertCount(1, $this->desk->conversations->inbox(ParticipantId::fromString('ada')));
    }

    /**
     * The handler filed the mail, and the worker stopped before the message was noted processed.
     */
    #[TestWith([''], 'without identifier')]
    #[TestWith(['<two words@example.org>'], 'with an identifier the help desk cannot note')]
    public function testAMailWithoutAUsableIdentifierHandedTwiceIsFiledOnce(string $messageId): void
    {
        $opening = Mail::raw(['Subject' => 'My invoice', 'Message-ID' => $messageId], "It is wrong.\r\n");
        $this->receive($opening);
        $this->store = new InMemoryRawMessageStore();
        $this->receive($opening);

        $requests = $this->requests('ada');
        self::assertCount(1, $requests);
        self::assertSame(['It is wrong.'], $this->bodies($requests[0]->conversation));
        self::assertSame([], $this->dispatcher->events, 'the mail is not taken for an answer to itself');

        $answer = Mail::raw(['Subject' => 'Re: My invoice', 'Message-ID' => str_replace('two', 'other', $messageId)], "Still wrong.\r\n");
        $this->receive($answer);
        $this->store = new InMemoryRawMessageStore();
        $this->receive($answer);

        self::assertCount(1, $this->requests('ada'));
        self::assertSame(['It is wrong.', 'Still wrong.'], $this->bodies($requests[0]->conversation));
        self::assertCount(1, $this->dispatcher->events, 'found by its subject once');
    }

    public function testAnAnswerOpensNothingInAHelpDeskThatNotesNoMail(): void
    {
        $this->desk = new Desk(notesMails: false);
        $id = $this->open('ada', 'Invoice');

        $this->receive(Mail::raw(['To' => new ReplyAddresses(self::SECRET)->for('support@example.com', $id->value), 'Subject' => 'Unrelated'], "By its address.\r\n"));
        $this->receive(Mail::raw(['Subject' => 'Re: Invoice', 'Message-ID' => '<m2@example.org>'], "By its subject.\r\n"));

        self::assertSame(['Please help', 'By its address.', 'By its subject.'], $this->bodies($id));
        self::assertCount(1, $this->requests('ada'));
    }

    public function testAReplyBringsBackARequesterWhoLeftTheConversation(): void
    {
        $id = $this->open('ada', 'Invoice');
        $this->desk->helpdesk->noteMail($id, '<sent-1@example.com>');
        $this->desk->conversations->leave($id, ParticipantId::fromString('ada'));

        $this->receive(Mail::raw(['In-Reply-To' => '<sent-1@example.com>'], "Still here.\r\n"));

        self::assertSame(['Please help', 'Still here.'], $this->bodies($id));
    }

    public function testAReplyToAClosedOrAnotherRequestOpensOne(): void
    {
        $closed = $this->open('ada', 'Invoice');
        $this->desk->helpdesk->noteMail($closed, '<sent-1@example.com>');
        $this->close($closed);
        $this->receive(Mail::raw(['In-Reply-To' => '<sent-1@example.com>'], "Reopen?\r\n"));
        self::assertCount(2, $this->requests('ada'));

        $bobs = $this->open('bob', 'Invoice');
        $this->desk->helpdesk->noteMail($bobs, '<sent-2@example.com>');
        $this->receive(Mail::raw(['Message-ID' => '<m3@x>', 'In-Reply-To' => '<sent-2@example.com>'], "Not mine.\r\n"));
        self::assertSame(['Please help'], $this->bodies($bobs));
        self::assertCount(3, $this->requests('ada'));
    }

    public function testWhatIsLeftToTheModeration(): void
    {
        $this->receive(Mail::raw(['From' => 'eve@example.org', 'Authentication-Results' => 'mx.example.com; dmarc=pass header.from=example.org']));
        $this->receive(Mail::raw(['Message-ID' => '<m2@x>'], "\r\n"));
        $this->receive(Mail::raw(['Message-ID' => '<m4@x>', 'From' => 'not an address']));
        $receiver = $this->receiver($this->handler());
        self::assertSame(Reason::Unauthenticated, $receiver->receive(Mail::raw(['Message-ID' => '<m5@x>', 'Authentication-Results' => 'mx.other.com; dmarc=pass header.from=example.org']), ['support@example.com'])->reasons[0]);

        self::assertSame([], $this->requests('ada'));
    }

    public function testAMessageWithoutIdentifierOrReplyUsesItsText(): void
    {
        $receiver = $this->receiver($this->handler(queue: 'billing'));
        $receipt = $receiver->receive(Mail::raw(['Message-ID' => ''], "> only a quote\r\n"), ['support@example.com']);
        self::assertNotNull($this->store->get($receipt->key));

        $tickets = $this->requests('ada');
        self::assertCount(1, $tickets);
        self::assertSame(['> only a quote'], $this->bodies($tickets[0]->conversation));
        self::assertSame('billing', $tickets[0]->queue()->value);
    }

    /**
     * @param class-string $event
     */
    private function failThenHandAgain(EventDispatcher $dispatcher, string $event, string $mail): void
    {
        $failing = static function (): never {
            throw new RuntimeException('The worker stopped.');
        };
        $dispatcher->addListener($event, $failing);

        try {
            $this->receive($mail);
            self::fail('The failure was swallowed.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The worker stopped.', $runtimeException->getMessage());
        }

        $dispatcher->removeListener($event, $failing);
        $this->store = new InMemoryRawMessageStore();
        $this->receive($mail);
    }

    private function open(string $requester, string $subject): ConversationId
    {
        return $this->desk->helpdesk->open(ParticipantId::fromString($requester), QueueName::fromString('support'), $subject, 'Please help')->conversation;
    }

    private function close(ConversationId $id): void
    {
        foreach (['resolve', 'close'] as $transition) {
            $this->desk->helpdesk->apply($id, $transition);
        }

        self::assertSame(Status::Closed, $this->desk->tickets->find($id)?->status());
    }

    /**
     * @return list<Ticket>
     */
    private function requests(string $requester): array
    {
        return $this->desk->helpdesk->requests(ParticipantId::fromString($requester));
    }

    /**
     * @return list<?string>
     */
    private function bodies(ConversationId $id): array
    {
        return array_map(static fn (Message $message): ?string => $message->body, $this->desk->conversations->messages($id, 10));
    }

    private function receive(string $raw, ?DateInterval $window = new DateInterval('P90D')): void
    {
        $this->receiver($this->handler($window))->receive($raw, []);
    }

    private function handler(?DateInterval $window = new DateInterval('P90D'), string $queue = 'support'): HelpdeskReplies
    {
        return new HelpdeskReplies($this->desk->helpdesk, $this->desk->conversations, $this->desk, QueueName::fromString($queue), $this->desk->clock, $window, $this->dispatcher);
    }

    private function receiver(HelpdeskReplies $handler): InboundMailReceiver
    {
        return new InboundMailReceiver(
            new MimeReader(),
            $this->store,
            new Router([new Route('support', 'support@example.com', 'h')]),
            new ScreeningPolicy(['mx.example.com']),
            new Handlers(['h' => $handler]),
            $this->desk->clock,
            65_536,
            replyAddresses: new ReplyAddresses(self::SECRET),
        );
    }
}
