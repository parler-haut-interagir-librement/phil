<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Tests\Unit\Application;

use DateTimeImmutable;
use InvalidArgumentException;
use LogicException;
use Phil\InboundMailBundle\Application\Action;
use Phil\InboundMailBundle\Application\Delivery;
use Phil\InboundMailBundle\Application\InboundMailReceiver;
use Phil\InboundMailBundle\Application\Screening;
use Phil\InboundMailBundle\Application\ScreeningPolicy;
use Phil\InboundMailBundle\Domain\Attachment;
use Phil\InboundMailBundle\Domain\Authentication\PublicSuffixList;
use Phil\InboundMailBundle\Domain\Authentication\Verdict;
use Phil\InboundMailBundle\Domain\Event\InboundMailScreened;
use Phil\InboundMailBundle\Domain\Exception\InvalidStoredMessage;
use Phil\InboundMailBundle\Domain\ForwardedMessage;
use Phil\InboundMailBundle\Domain\InboundMessage;
use Phil\InboundMailBundle\Domain\Kept;
use Phil\InboundMailBundle\Domain\Outcome;
use Phil\InboundMailBundle\Domain\RawMessage;
use Phil\InboundMailBundle\Domain\Reason;
use Phil\InboundMailBundle\Domain\Receipt;
use Phil\InboundMailBundle\Domain\ReplyAddresses;
use Phil\InboundMailBundle\Domain\Routing\Route;
use Phil\InboundMailBundle\Domain\Routing\Router;
use Phil\InboundMailBundle\Infrastructure\Memory\InMemoryRawMessageStore;
use Phil\InboundMailBundle\Tests\Unit\Fixture\CountingScanner;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Directory;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Dispatcher;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Handlers;
use Phil\InboundMailBundle\Tests\Unit\Fixture\Mail;
use Phil\InboundMailBundle\Tests\Unit\Fixture\RecordingHandler;
use Phil\MimeReader\Limits;
use Phil\MimeReader\MimeReader;
use Phil\UploadScan\Decision;
use Phil\UploadScan\FakeScanner;
use Phil\UploadScan\OnScanError;
use Phil\UploadScan\ScanPolicy;
use Phil\UploadScan\ScanResult;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\Clock\MockClock;

#[CoversClass(InboundMailReceiver::class)]
#[CoversClass(Screening::class)]
#[CoversClass(ScreeningPolicy::class)]
#[CoversClass(Delivery::class)]
#[CoversClass(InboundMessage::class)]
#[CoversClass(Attachment::class)]
#[CoversClass(Receipt::class)]
#[CoversClass(Kept::class)]
#[CoversClass(InboundMailScreened::class)]
#[CoversClass(ForwardedMessage::class)]
final class InboundMailReceiverTest extends TestCase
{
    private const string SECRET = 'a secret of thirty-two bytes!!!!';

    private InMemoryRawMessageStore $store;

    private RecordingHandler $support;

    private RecordingHandler $sales;

    private Dispatcher $dispatcher;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->store = new InMemoryRawMessageStore();
        $this->support = new RecordingHandler();
        $this->sales = new RecordingHandler();
        $this->dispatcher = new Dispatcher();
        $this->clock = new MockClock('2026-12-04 10:00:00', 'UTC');
    }

    public function testAnAuthenticatedMessageIsDelivered(): void
    {
        $raw = Mail::raw([
            'Subject' => '=?UTF-8?Q?Caf=C3=A9?=',
            'In-Reply-To' => '<parent@example.com> <other@example.com>',
            'References' => '<root@example.com> <parent@example.com>',
        ], "Yes please.\r\n\r\nOn Monday, Bob wrote:\r\n> Coffee?\r\n");
        $receipt = $this->receiver()->receive($raw, ['Support@Example.com']);
        $key = RawMessage::keyOf('<m1@example.org>', ['support@example.com'], $raw);

        self::assertEquals(new Receipt(Outcome::Delivered, $key, 'support'), $receipt);
        self::assertCount(1, $this->support->deliveries);
        self::assertSame([], $this->sales->deliveries);

        $delivery = $this->support->deliveries[0];
        self::assertFalse($delivery->held);
        self::assertSame([], $delivery->reasons);
        self::assertSame('support', $delivery->route->route->name);
        self::assertNull($delivery->route->subaddress);

        $message = $delivery->message;
        self::assertSame($key, $message->key);
        self::assertSame(['support@example.com'], $message->recipients);
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00 UTC'), $message->receivedAt);
        self::assertSame('ada@example.org', $message->from?->address);
        self::assertSame('Ada', $message->from->name);
        self::assertSame('Café', $message->subject);
        self::assertSame('m1@example.org', $message->messageId);
        self::assertSame('parent@example.com', $message->inReplyTo);
        self::assertSame(['root@example.com', 'parent@example.com'], $message->references);
        self::assertSame("Yes please.\r\n\r\nOn Monday, Bob wrote:\r\n> Coffee?\r\n", $message->text);
        self::assertNull($message->html);
        self::assertSame('Yes please.', $message->reply);
        self::assertSame([], $message->attachments);
        self::assertSame(Verdict::Pass, $message->verdict);
        self::assertCount(1, $message->authentication->results);
        self::assertNull($message->thread);

        self::assertEquals([new InboundMailScreened($key, Outcome::Delivered, 'support', [])], $this->dispatcher->events);
    }

    public function testAMessageWithoutIdentifiersOrText(): void
    {
        $raw = Mail::raw(['Message-ID' => '<>', 'Content-Type' => 'text/html'], '<p>Hi</p>');
        $this->receiver()->receive($raw, ['support@example.com']);
        $message = $this->support->deliveries[0]->message;

        self::assertNull($message->messageId);
        self::assertNull($message->inReplyTo);
        self::assertSame([], $message->references);
        self::assertNull($message->text);
        self::assertSame('<p>Hi</p>', $message->html);
        self::assertSame('', $message->reply);
    }

    public function testOnlyTheLastHundredReferencesAreKept(): void
    {
        $references = implode(' ', array_map(static fn (int $i): string => '<r'.$i.'@example.com>', range(1, 105)));
        $this->receiver()->receive(Mail::raw(['References' => $references]), ['support@example.com']);
        $kept = $this->support->deliveries[0]->message->references;

        self::assertCount(InboundMailReceiver::MAX_REFERENCES, $kept);
        self::assertSame('r6@example.com', $kept[0]);
        self::assertSame('r105@example.com', $kept[99]);
    }

    public function testAMessageReceivedTwiceIsDeliveredOnce(): void
    {
        $receiver = $this->receiver();
        $first = $receiver->receive(Mail::raw(), ['support@example.com']);
        $second = $receiver->receive(Mail::raw(['Received' => 'from relay']), ['support@example.com']);

        self::assertSame(Outcome::Delivered, $first->outcome);
        self::assertEquals(new Receipt(Outcome::Duplicate, $first->key), $second);
        self::assertCount(1, $this->support->deliveries);
        self::assertEquals(new InboundMailScreened($first->key, Outcome::Duplicate, null, []), $this->dispatcher->events[1]);
    }

    public function testKeepThenProcess(): void
    {
        $receiver = $this->receiver();
        $kept = $receiver->keep(Mail::raw(), ['support@example.com']);

        self::assertTrue($kept->new);
        self::assertFalse($receiver->keep(Mail::raw(), ['support@example.com'])->new);
        self::assertSame($kept->key, $receiver->keep(Mail::raw(), ['support@example.com'])->key);
        self::assertEquals(new DateTimeImmutable('2026-12-04 10:00:00 UTC'), $this->store->get($kept->key)?->receivedAt);

        self::assertSame(Outcome::Delivered, $receiver->process($kept->key)->outcome);
        self::assertSame(Outcome::Delivered, $receiver->process($kept->key)->outcome, 'processed again: the handler creates once per key');
        self::assertCount(2, $this->support->deliveries);
    }

    public function testAMessageIncineratedBeforeItWasProcessed(): void
    {
        $key = str_repeat('a', 64);

        self::assertEquals(new Receipt(Outcome::Ignored, $key, null, [Reason::Incinerated]), $this->receiver()->process($key));
        self::assertEquals([new InboundMailScreened($key, Outcome::Ignored, null, [Reason::Incinerated])], $this->dispatcher->events);
    }

    public function testTheSizeOfAMessage(): void
    {
        $receiver = $this->receiver(maxBytes: 2048);
        $raw = Mail::raw();
        $raw .= str_repeat('x', 2048 - \strlen($raw));

        self::assertTrue($receiver->keep($raw, ['support@example.com'])->new);

        $this->expectExceptionObject(InvalidStoredMessage::because('A message is kept up to 2048 bytes.'));

        $receiver->keep($raw.'x', ['support@example.com']);
    }

    public function testAMessageSentByAProgramIsIgnored(): void
    {
        foreach (['auto-replied', 'Auto-Generated; owner-email="a@example.org"', ' auto-notified '] as $value) {
            $receipt = $this->receiver()->receive(Mail::raw(['Auto-Submitted' => $value, 'Message-ID' => '<'.hash('sha256', $value).'@x>']), ['support@example.com']);

            self::assertSame(Outcome::Ignored, $receipt->outcome);
            self::assertSame([Reason::AutoSubmitted], $receipt->reasons);
        }

        self::assertSame([], $this->support->deliveries);
        self::assertSame(Outcome::Delivered, $this->receiver()->receive(Mail::raw(['Auto-Submitted' => ' No ']), ['support@example.com'])->outcome);
        self::assertSame(Outcome::Delivered, $this->receiver()->receive(Mail::raw(['Auto-Submitted' => 'no ; reason="x"', 'Message-ID' => '<m2@x>']), ['support@example.com'])->outcome);
    }

    public function testEveryAddresseeIsRoutedUpToAHundredOfEachField(): void
    {
        $others = static fn (int $count): string => implode(', ', array_map(static fn (int $i): string => 'u'.$i.'@example.net', range(1, $count)));

        self::assertSame('sales', $this->receiver()->receive(Mail::raw(['To' => 'a@example.net, sales@example.com', 'Message-ID' => '<t1@x>']))->route);
        self::assertSame('sales', $this->receiver()->receive(Mail::raw(['Cc' => 'a@example.net, sales@example.com', 'To' => 'b@example.net', 'Message-ID' => '<t2@x>']))->route);
        self::assertSame('sales', $this->receiver()->receive(Mail::raw(['To' => $others(99).', sales@example.com', 'Message-ID' => '<t3@x>']))->route);
        self::assertSame(Outcome::Unrouted, $this->receiver()->receive(Mail::raw(['To' => $others(100).', sales@example.com', 'Message-ID' => '<t4@x>']))->outcome);
        self::assertSame('sales', $this->receiver()->receive(Mail::raw(['To' => 'b@example.net', 'Cc' => $others(99).', sales@example.com', 'Message-ID' => '<t5@x>']))->route);
        self::assertSame(Outcome::Unrouted, $this->receiver()->receive(Mail::raw(['To' => 'b@example.net', 'Cc' => $others(100).', sales@example.com', 'Message-ID' => '<t6@x>']))->outcome);
    }

    public function testWithoutDispatcher(): void
    {
        self::assertSame(Outcome::Delivered, $this->receiver(dispatch: false)->receive(Mail::raw(), ['support@example.com'])->outcome);
        self::assertSame([], $this->dispatcher->events);
    }

    public function testAMessageNoRouteTakes(): void
    {
        $receipt = $this->receiver()->receive(Mail::raw(), ['nobody@example.com']);

        self::assertSame(Outcome::Unrouted, $receipt->outcome);
        self::assertNull($receipt->route);
        self::assertSame([], $this->support->deliveries);
    }

    public function testTheAddresseesStandInForMissingEnvelopeRecipients(): void
    {
        $receipt = $this->receiver()->receive(Mail::raw(['To' => 'someone@example.net', 'Cc' => 'Sales <sales@example.com>']));

        self::assertSame('sales', $receipt->route);
        self::assertSame(['someone@example.net', 'sales@example.com'], $this->sales->deliveries[0]->message->recipients);
        self::assertSame(Outcome::Unrouted, $this->receiver()->receive(Mail::raw(['Message-ID' => '<m2@x>']), ['someone@example.net'])->outcome, 'the envelope wins over the addressees');
    }

    public function testADmarcFailureIsRejectedWithoutScanning(): void
    {
        $scanner = new CountingScanner();
        $raw = Mail::withAttachment('data', ['Authentication-Results' => 'mx.example.com; dmarc=fail header.from=example.org']);
        $receipt = $this->receiver(scanner: $scanner)->receive($raw, ['support@example.com']);

        self::assertSame(Outcome::Rejected, $receipt->outcome);
        self::assertSame('support', $receipt->route);
        self::assertSame([Reason::AuthenticationFailed], $receipt->reasons);
        self::assertSame(0, $scanner->scans);
        self::assertSame([], $this->support->deliveries);
    }

    public function testAnUnauthenticatedMessageIsHeldOrRejected(): void
    {
        $raw = Mail::raw(['Authentication-Results' => 'evil.example; dmarc=pass header.from=example.org']);
        $receipt = $this->receiver()->receive($raw, ['support@example.com']);

        self::assertSame(Outcome::Held, $receipt->outcome);
        self::assertSame([Reason::Unauthenticated], $receipt->reasons);
        self::assertTrue($this->support->deliveries[0]->held);
        self::assertSame([Reason::Unauthenticated], $this->support->deliveries[0]->reasons);
        self::assertSame(Verdict::None, $this->support->deliveries[0]->message->verdict);

        $receipt = $this->receiver(policy: new ScreeningPolicy(['mx.example.com'], Action::Reject))->receive(Mail::raw(['Authentication-Results' => [], 'Message-ID' => '<m3@x>']), ['support@example.com']);
        self::assertSame(Outcome::Rejected, $receipt->outcome);
        self::assertSame([Reason::Unauthenticated], $receipt->reasons);
        self::assertCount(1, $this->support->deliveries);
    }

    public function testAMessageOfSeveralAuthorsIsNotAuthenticated(): void
    {
        $receipt = $this->receiver()->receive(Mail::raw(['From' => 'ada@example.org, bob@example.org']), ['support@example.com']);

        self::assertSame([Reason::Unauthenticated], $receipt->reasons);
        self::assertSame('ada@example.org', $this->support->deliveries[0]->message->from?->address);

        $this->receiver()->receive(Mail::raw(['From' => 'not an address', 'Message-ID' => '<m4@x>']), ['support@example.com']);
        self::assertSame(Verdict::None, $this->support->deliveries[1]->message->verdict);
    }

    public function testTheSenderDirectory(): void
    {
        $directory = new Directory(['ada@example.org']);
        self::assertSame(Outcome::Delivered, $this->receiver(senders: $directory)->receive(Mail::raw(['From' => 'Ada@Example.org']), ['support+1@example.com'])->outcome);
        self::assertSame([['ada@example.org', 'support']], $directory->asked);

        $stranger = Mail::raw(['From' => 'eve@example.org', 'Authentication-Results' => 'mx.example.com; dkim=pass header.d=example.org']);
        $receipt = $this->receiver(senders: $directory)->receive($stranger, ['support@example.com']);
        self::assertSame(Outcome::Held, $receipt->outcome);
        self::assertSame([Reason::UnknownSender], $receipt->reasons);

        $receipt = $this->receiver(policy: new ScreeningPolicy(['mx.example.com'], unknownSender: Action::Reject), senders: $directory)->receive($stranger, ['sales@example.com']);
        self::assertSame(Outcome::Rejected, $receipt->outcome);
        self::assertSame([Reason::UnknownSender], $receipt->reasons);

        $receipt = $this->receiver(policy: new ScreeningPolicy(['mx.example.com'], unknownSender: Action::Accept), senders: $directory)->receive($stranger, ['sales+x@example.com']);
        self::assertSame(Outcome::Delivered, $receipt->outcome);

        $unauthenticated = new Directory();
        $this->receiver(senders: $unauthenticated)->receive(Mail::raw(['Authentication-Results' => [], 'Message-ID' => '<m5@x>']), ['support@example.com']);
        self::assertSame([], $unauthenticated->asked, 'an author nobody authenticated is not looked up');
    }

    public function testASignedReplyAddressGivesItsThread(): void
    {
        $addresses = new ReplyAddresses(self::SECRET);
        $receiver = $this->receiver(replyAddresses: $addresses);

        self::assertSame(Outcome::Delivered, $receiver->receive(Mail::raw(), [$addresses->for('support@example.com', 'ticket-7')])->outcome);
        self::assertSame('ticket-7', $this->support->deliveries[0]->message->thread);

        $forged = str_replace('ticket-7', 'ticket-8', $addresses->for('support@example.com', 'ticket-7'));
        $receipt = $receiver->receive(Mail::raw(['Message-ID' => '<m6@x>']), [$forged]);
        self::assertSame(Outcome::Held, $receipt->outcome);
        self::assertSame([Reason::ForgedReplyAddress], $receipt->reasons);
        self::assertNull($this->support->deliveries[1]->message->thread);

        self::assertSame(Outcome::Delivered, $receiver->receive(Mail::raw(['Message-ID' => '<m7@x>']), ['support+news@example.com'])->outcome, 'a sub-address that is no token');
        self::assertSame(Outcome::Delivered, $this->receiver()->receive(Mail::raw(['Message-ID' => '<m8@x>']), [$forged])->outcome, 'no reply addresses configured');
        self::assertNull($this->support->deliveries[3]->message->thread);
    }

    public function testAMessageCutByALimitIsHeld(): void
    {
        $receiver = $this->receiver(reader: new MimeReader(new Limits(maxParts: 2)));
        $receipt = $receiver->receive(Mail::withAttachment('data'), ['support@example.com']);

        self::assertSame(Outcome::Held, $receipt->outcome);
        self::assertContains(Reason::Truncated, $receipt->reasons);

        $held = Mail::raw(['Content-Type' => 'message/rfc822', 'Message-ID' => '<m2@x>'], "Content-Type: multipart/mixed; boundary=\"b\"\r\n\r\n--b\r\n\r\nHi\r\n--b--\r\n");
        $receipt = $this->receiver(reader: new MimeReader(new Limits(maxParts: 2)))->receive($held, ['support@example.com']);
        self::assertSame([Reason::Truncated], $receipt->reasons, 'a cut inside a held message counts');
    }

    public function testAMessageThatCanBeReadInSeveralWaysIsHeld(): void
    {
        $twoBoundaries = Mail::raw(['Content-Type' => 'multipart/mixed; boundary=a; boundary=b'], "--a\r\nContent-Type: application/zip\r\n\r\nPK\r\n--a--\r\n--b\r\n\r\nHi\r\n--b--\r\n");
        $receipt = $this->receiver()->receive($twoBoundaries, ['support@example.com']);

        self::assertSame(Outcome::Held, $receipt->outcome);
        self::assertSame([Reason::Truncated], $receipt->reasons);
    }

    public function testAMessageNestedTooDeeplyIsHeldForThatReason(): void
    {
        $held = Mail::raw(['Content-Type' => 'message/rfc822', 'Message-ID' => '<m2@x>'], "Content-Type: multipart/mixed; boundary=\"b\"\r\n\r\n--b\r\n\r\nHi\r\n--b--\r\n");
        $receipt = $this->receiver(reader: new MimeReader(new Limits(maxDepth: 2)), maxDepth: 2)->receive($held, ['support@example.com']);

        self::assertSame(Outcome::Held, $receipt->outcome);
        self::assertSame([Reason::TooDeeplyNested], $receipt->reasons);

        $receipt = $this->receiver(reader: new MimeReader(new Limits(maxDepth: 3)), maxDepth: 3)->receive(Mail::raw(['Message-ID' => '<m3@x>'] + ['Content-Type' => 'message/rfc822'], "Content-Type: multipart/mixed; boundary=\"b\"\r\n\r\n--b\r\n\r\nHi\r\n--b--\r\n"), ['support@example.com']);
        self::assertSame(Outcome::Delivered, $receipt->outcome, 'one level more is read whole');

        $deep = Mail::raw(['Content-Type' => 'multipart/mixed; boundary="o"', 'Message-ID' => '<m4@x>'], "--o\r\nContent-Type: multipart/mixed; boundary=\"i\"\r\n\r\n--i\r\n\r\nHi\r\n--i--\r\n--o--\r\n");
        $receipt = $this->receiver(reader: new MimeReader(new Limits(maxDepth: 2, maxParts: 2)), maxDepth: 2)->receive($deep, ['support@example.com']);
        self::assertSame([Reason::TooDeeplyNested], $receipt->reasons, 'a multipart at the depth limit, the parts budget spent at once');

        $receipt = $this->receiver(reader: new MimeReader(new Limits(maxParts: 1)), maxDepth: 2)->receive(Mail::raw(['Content-Type' => 'multipart/mixed; boundary="o"', 'Message-ID' => '<m5@x>'], "--o\r\n\r\nHi\r\n--o--\r\n"), ['support@example.com']);
        self::assertSame([Reason::Truncated], $receipt->reasons, 'the top multipart, cut by the parts budget, is not too deep');

        $receipt = $this->receiver(reader: new MimeReader(new Limits(maxParts: 2)), maxDepth: 3)->receive(Mail::raw(['Content-Type' => 'message/rfc822', 'Message-ID' => '<m6@x>'], $this->held(2, "Hi\r\n")), ['support@example.com']);
        self::assertSame([Reason::Truncated], $receipt->reasons, 'a held message cut by the parts budget above the depth limit');

        $receipt = $this->receiver(reader: new MimeReader(new Limits(maxBytes: 400)), maxDepth: 1)->receive(Mail::raw(['Message-ID' => '<m7@x>'], str_repeat('x', 1000)), ['support@example.com']);
        self::assertSame([Reason::Truncated], $receipt->reasons, 'a text cut at the depth limit is no container');

        $receipt = $this->receiver(reader: new MimeReader(new Limits(maxDepth: 3)), maxDepth: 2)->receive(Mail::raw(['Content-Type' => 'message/rfc822', 'Message-ID' => '<m8@x>'], "Content-Type: multipart/mixed; boundary=\"b\"\r\n\r\n\r\n"), ['support@example.com']);
        self::assertSame(Outcome::Delivered, $receipt->outcome, 'a multipart without parts, read whole at the depth limit');
    }

    public function testTheDepthOfTheDefaultReader(): void
    {
        $receiver = new InboundMailReceiver(new MimeReader(), $this->store, new Router([new Route('support', 'support@example.com', 'app.support')]), new ScreeningPolicy(['mx.example.com']), new Handlers(['app.support' => $this->support]), $this->clock, 1_048_576);
        $receipt = $receiver->receive(Mail::raw(['Content-Type' => 'message/rfc822', 'Message-ID' => '<d1@x>'], $this->held(11, "Hi\r\n")), ['support@example.com']);
        self::assertSame([Reason::TooDeeplyNested], $receipt->reasons, 'twelve levels, the message counted');

        $receiver = new InboundMailReceiver(new MimeReader(new Limits(maxParts: 11)), $this->store, new Router([new Route('support', 'support@example.com', 'app.support')]), new ScreeningPolicy(['mx.example.com']), new Handlers(['app.support' => $this->support]), $this->clock, 1_048_576);
        $receipt = $receiver->receive(Mail::raw(['Content-Type' => 'message/rfc822', 'Message-ID' => '<d2@x>'], $this->held(10, "Hi\r\n")), ['support@example.com']);
        self::assertSame([Reason::Truncated], $receipt->reasons, 'cut by the parts budget at the eleventh level');
    }

    public function testTheAttachmentsOfAForwardedMessageSayWhereTheyComeFrom(): void
    {
        $inner = "From: Bob <bob@example.net>\r\nSubject: =?UTF-8?Q?Re=C3=A7u?=\r\nMessage-ID: <inner@example.net>\r\nDate: Tue, 1 Dec 2026 09:30:00 -0500 (EST)\r\n"
            ."Content-Type: multipart/mixed; boundary=\"i\"\r\n\r\n--i\r\nContent-Type: text/plain\r\n\r\nThe receipt.\r\n"
            ."--i\r\nContent-Type: application/pdf\r\nContent-Disposition: attachment; filename=\"invoice.pdf\"\r\n\r\ninner pdf\r\n--i--\r\n";
        $body = "--o\r\nContent-Type: text/plain\r\n\r\nForwarding.\r\n"
            ."--o\r\nContent-Type: application/pdf\r\nContent-Disposition: attachment; filename=\"invoice.pdf\"\r\n\r\nouter pdf\r\n"
            ."--o\r\nContent-Type: message/rfc822\r\nContent-Disposition: inline\r\n\r\n".$inner
            ."--o--\r\n";
        $scanner = new CountingScanner();
        $receipt = $this->receiver(scanner: $scanner)->receive(Mail::raw(['Content-Type' => 'multipart/mixed; boundary="o"'], $body), ['support@example.com']);

        self::assertSame(Outcome::Delivered, $receipt->outcome);
        self::assertSame(2, $scanner->scans);
        [$outer, $forwarded] = $this->support->deliveries[0]->message->attachments;
        self::assertSame(['invoice.pdf', 'outer pdf', []], [$outer->filename, $outer->part->content(), $outer->provenance]);
        self::assertSame(['invoice.pdf', 'inner pdf'], [$forwarded->filename, $forwarded->part->content()]);
        self::assertCount(1, $forwarded->provenance);
        $origin = $forwarded->provenance[0];
        self::assertSame(['bob@example.net', 'Reçu', 'inner@example.net', '2026-12-01T09:30:00-05:00'], [$origin->from?->address, $origin->subject, $origin->messageId, $origin->sentAt?->format(\DATE_ATOM)]);
    }

    public function testAnAttachmentForwardedTwiceNamesBothMessages(): void
    {
        $innermost = "From: carol@example.org\r\nContent-Type: multipart/mixed; boundary=\"c\"\r\n\r\n--c\r\nContent-Disposition: attachment; filename=\"a.pdf\"\r\n\r\npdf\r\n--c--\r\n";
        $inner = "From: bob@example.net\r\nContent-Type: message/rfc822\r\n\r\n".$innermost;
        $this->receiver(scanner: new CountingScanner())->receive(Mail::raw(['Content-Type' => 'message/rfc822'], $inner), ['support@example.com']);

        $provenance = $this->support->deliveries[0]->message->attachments[0]->provenance;
        self::assertSame(['bob@example.net', 'carol@example.org'], array_map(static fn (ForwardedMessage $forwarded): ?string => $forwarded->from?->address, $provenance), 'the outermost first');
    }

    public function testAnInfectedAttachmentOfAForwardedMessageRejects(): void
    {
        $inner = "From: bob@example.net\r\nContent-Type: multipart/mixed; boundary=\"i\"\r\n\r\n--i\r\nContent-Disposition: attachment; filename=\"x.com\"\r\n\r\n".FakeScanner::eicar()."\r\n--i--\r\n";
        $body = "--o\r\nContent-Type: message/rfc822\r\n\r\n".$inner."--o--\r\n";
        $receipt = $this->receiver(scanner: new CountingScanner())->receive(Mail::raw(['Content-Type' => 'multipart/mixed; boundary="o"'], $body), ['support@example.com']);

        self::assertSame([Outcome::Rejected, [Reason::InfectedAttachment]], [$receipt->outcome, $receipt->reasons]);
    }

    public function testAMessageWhoseHandlerFailedIsProcessedWhenReceivedAgain(): void
    {
        $this->support->fail = true;
        $receiver = $this->receiver();

        try {
            $receiver->receive(Mail::raw(), ['support@example.com']);
            self::fail('The exception of the handler goes through.');
        } catch (RuntimeException) {
        }

        $again = $receiver->receive(Mail::raw(), ['support@example.com']);
        self::assertSame(Outcome::Delivered, $again->outcome, 'a retry of the mail server is not a duplicate');
        self::assertTrue($this->store->isProcessed($again->key));
        self::assertSame(Outcome::Duplicate, $receiver->receive(Mail::raw(), ['support@example.com'])->outcome);
        self::assertCount(1, $this->support->deliveries);
    }

    public function testEveryOutcomeOfAKeptMessageIsNotedProcessed(): void
    {
        $receiver = $this->receiver();

        foreach ([
            Mail::raw(['Auto-Submitted' => 'auto-replied', 'Message-ID' => '<a@x>']),
            Mail::raw(['To' => 'nobody@example.com', 'Message-ID' => '<b@x>']),
            Mail::raw(['Authentication-Results' => 'mx.example.com; dmarc=fail header.from=example.org', 'Message-ID' => '<c@x>']),
        ] as $raw) {
            $receipt = $receiver->receive($raw);
            self::assertTrue($this->store->isProcessed($receipt->key), $receipt->outcome->value);
        }
    }

    public function testThePublicSuffixListAlignsSiblingsOfOneOrganization(): void
    {
        $suffixes = PublicSuffixList::fromString("com\nco.uk\ngithub.io\n");
        $raw = Mail::raw(['From' => 'news@news.example.co.uk', 'Authentication-Results' => 'mx.example.com; dkim=pass header.d=mail.example.co.uk']);

        self::assertSame(Outcome::Held, $this->receiver()->receive($raw, ['support@example.com'])->outcome, 'a sibling does not align without the list');

        $this->store = new InMemoryRawMessageStore();
        $receipt = $this->receiver(new ScreeningPolicy(['mx.example.com'], publicSuffixes: $suffixes))->receive($raw, ['support@example.com']);
        self::assertSame(Outcome::Delivered, $receipt->outcome);

        $this->store = new InMemoryRawMessageStore();
        $hosted = Mail::raw(['From' => 'a@a.github.io', 'Authentication-Results' => 'mx.example.com; dkim=pass header.d=b.github.io']);
        self::assertSame(Outcome::Held, $this->receiver(new ScreeningPolicy(['mx.example.com'], publicSuffixes: $suffixes))->receive($hosted, ['support@example.com'])->outcome);
    }

    public function testTheSubjectOfTheThread(): void
    {
        $this->receiver()->receive(Mail::raw(['Subject' => 'RE: TR : Facture  N° 12']), ['support@example.com']);

        self::assertSame('facture n° 12', $this->support->deliveries[0]->message->threadSubject());
    }

    public function testAttachmentsWithoutScanner(): void
    {
        $receipt = $this->receiver()->receive(Mail::withAttachment('data'), ['support@example.com']);

        self::assertSame(Outcome::Held, $receipt->outcome);
        self::assertSame([Reason::UnscannedAttachment], $receipt->reasons);

        $attachment = $this->support->deliveries[0]->message->attachments[0];
        self::assertSame('file.bin', $attachment->filename);
        self::assertSame('application/octet-stream', $attachment->type);
        self::assertSame(InboundMailReceiver::NO_SCANNER, $attachment->scan->reason);
        self::assertSame(Decision::Reject, $attachment->decision);
        self::assertFalse($attachment->kept());
        self::assertSame([], $this->support->deliveries[0]->message->keptAttachments());
        self::assertSame('See attached.', $this->support->deliveries[0]->message->reply);
    }

    public function testACleanAttachmentIsKept(): void
    {
        $scanner = new CountingScanner();
        $receipt = $this->receiver(scanner: $scanner)->receive(Mail::withAttachment('data'), ['support@example.com']);

        self::assertSame(Outcome::Delivered, $receipt->outcome);
        self::assertSame(1, $scanner->scans);
        self::assertFalse(\is_resource($scanner->streams[0]), 'the stream is closed after the scan');

        $message = $this->support->deliveries[0]->message;
        self::assertTrue($message->attachments[0]->scan->isClean());
        self::assertSame(Decision::Accept, $message->attachments[0]->decision);
        self::assertSame($message->attachments, $message->keptAttachments());
        self::assertSame('data', $message->attachments[0]->part->content());

        $clean = $message->attachments[0];
        $refused = new Attachment($clean->part, $clean->filename, $clean->type, ScanResult::error('down'), Decision::Reject);
        $mixed = new InboundMessage(
            $message->key,
            $message->part,
            $message->receivedAt,
            $message->recipients,
            $message->from,
            $message->subject,
            $message->messageId,
            $message->inReplyTo,
            $message->references,
            $message->text,
            $message->html,
            $message->reply,
            [$refused, $clean],
            $message->authentication,
            $message->verdict,
            $message->thread,
        );
        self::assertSame([$clean], $mixed->keptAttachments());
    }

    public function testAnInfectedAttachmentRejectsItsMessage(): void
    {
        $receipt = $this->receiver(scanner: new CountingScanner())->receive(Mail::withAttachment(FakeScanner::eicar()), ['support@example.com']);

        self::assertSame(Outcome::Rejected, $receipt->outcome);
        self::assertSame([Reason::InfectedAttachment], $receipt->reasons);
        self::assertSame([], $this->support->deliveries);
    }

    public function testAnUnscannedAttachmentFlagged(): void
    {
        $policy = new ScreeningPolicy(['mx.example.com'], scanPolicy: new ScanPolicy(OnScanError::AcceptAndFlag));
        $receipt = $this->receiver(policy: $policy, scanner: new CountingScanner(new FakeScanner(error: 'clamd is down')))->receive(Mail::withAttachment('data'), ['support@example.com']);

        self::assertSame(Outcome::Held, $receipt->outcome);
        self::assertSame([Reason::FlaggedAttachment], $receipt->reasons);
        self::assertTrue($this->support->deliveries[0]->message->attachments[0]->kept());
    }

    public function testReasonsAreGivenOnceInTheOrderFound(): void
    {
        $raw = Mail::withAttachment('data', ['Authentication-Results' => []]);
        $raw = str_replace("--b1--\r\n", "--b1\r\nContent-Disposition: attachment; filename=two.bin\r\n\r\nmore\r\n--b1--\r\n", $raw);

        $receipt = $this->receiver()->receive($raw, ['support@example.com']);

        self::assertSame([Reason::Unauthenticated, Reason::UnscannedAttachment], $receipt->reasons);
        self::assertCount(2, $this->support->deliveries[0]->message->attachments);
    }

    public function testAFailingHandlerLeavesTheMessageToProcessAgain(): void
    {
        $this->support->fail = true;
        $receiver = $this->receiver();

        try {
            $receiver->receive(Mail::raw(), ['support@example.com']);
            self::fail('The exception of the handler goes through.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The handler failed.', $runtimeException->getMessage());
        }

        self::assertSame([], $this->dispatcher->events);
        $key = RawMessage::keyOf('m1@example.org', ['support@example.com'], '');
        self::assertSame(Outcome::Delivered, $receiver->process($key)->outcome);
    }

    public function testAHandlerOfTheWrongType(): void
    {
        $receiver = new InboundMailReceiver(new MimeReader(), $this->store, new Router([new Route('support', 'support@example.com', 'app.wrong')]), new ScreeningPolicy(['mx.example.com']), new Handlers(['app.wrong' => new stdClass()]), $this->clock, 4096);

        $this->expectExceptionObject(new LogicException('The handler "app.wrong" of the route "support" does not implement Phil\InboundMailBundle\Application\Contract\InboundMailHandlerInterface.'));

        $receiver->receive(Mail::raw(), ['support@example.com']);
    }

    public function testAnUnauthenticatedMessageIsNeverAccepted(): void
    {
        self::assertSame(Action::Hold, new ScreeningPolicy()->unauthenticated);
        self::assertSame(Action::Hold, new ScreeningPolicy()->unknownSender);
        self::assertSame([], new ScreeningPolicy()->trustedServers);
        self::assertEquals(new ScanPolicy(), new ScreeningPolicy()->scanPolicy);

        $this->expectExceptionObject(new InvalidArgumentException('An unauthenticated message is held or rejected, never accepted: anyone can write any author.'));

        new ScreeningPolicy([], Action::Accept);
    }

    /**
     * A text held in as many message/rfc822 parts as asked, each inside the other.
     */
    private function held(int $levels, string $text): string
    {
        return str_repeat("Content-Type: message/rfc822\r\n\r\n", $levels)."Content-Type: text/plain\r\n\r\n".$text;
    }

    private function receiver(
        ?ScreeningPolicy $policy = null,
        ?CountingScanner $scanner = null,
        ?Directory $senders = null,
        ?ReplyAddresses $replyAddresses = null,
        ?MimeReader $reader = null,
        int $maxBytes = 1_048_576,
        bool $dispatch = true,
        int $maxDepth = 12,
    ): InboundMailReceiver {
        return new InboundMailReceiver(
            $reader ?? new MimeReader(),
            $this->store,
            new Router([new Route('support', 'support@example.com', 'app.support'), new Route('sales', 'sales@example.com', 'app.sales')]),
            $policy ?? new ScreeningPolicy(['mx.example.com']),
            new Handlers(['app.support' => $this->support, 'app.sales' => $this->sales]),
            $this->clock,
            $maxBytes,
            $scanner,
            $senders,
            $replyAddresses,
            $dispatch ? $this->dispatcher : null,
            $maxDepth,
        );
    }
}
