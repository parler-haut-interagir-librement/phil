<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Tests\Unit\Application;

use Override;
use Phil\BounceParser\BounceKind;
use Phil\BounceParser\BounceParser;
use Phil\BounceParser\Contract\ReportAuthenticator;
use Phil\BounceParser\FeedbackReport;
use Phil\BounceParser\Mime\Part;
use Phil\BounceParser\Verp;
use Phil\NewsletterBundle\Application\Bounces\BounceHandler;
use Phil\NewsletterBundle\Application\Bounces\BounceOutcome;
use Phil\NewsletterBundle\Application\Contract\BounceMailbox;
use Phil\NewsletterBundle\Application\Event\AudienceChanged;
use Phil\NewsletterBundle\Application\Handler\FetchBouncesHandler;
use Phil\NewsletterBundle\Application\Message\FetchBounces;
use Phil\NewsletterBundle\Domain\Enum\AudienceEventType;
use Phil\NewsletterBundle\Domain\Enum\DeliveryStatus;
use Phil\NewsletterBundle\Domain\Enum\SubscriberStatus;
use Phil\NewsletterBundle\Domain\Model\Delivery;
use Phil\NewsletterBundle\Domain\Model\Subscriber;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Phil\NewsletterBundle\Infrastructure\Site\ConfiguredSite;
use Phil\NewsletterBundle\Tests\Unit\Fixture\Newsletter;
use Phil\NewsletterBundle\Tests\Unit\Fixture\RecordingLockStore;
use Phil\NewsletterBundle\Tests\Unit\Fixture\ScriptedMailbox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Lock\LockFactory;

#[CoversClass(BounceHandler::class)]
#[CoversClass(BounceOutcome::class)]
#[CoversClass(FetchBouncesHandler::class)]
final class BouncesTest extends TestCase
{
    private const string KEY = 'a-verp-key-of-sixteen-bytes';

    private Newsletter $newsletter;

    private Verp $verp;

    protected function setUp(): void
    {
        $this->newsletter = new Newsletter();
        $this->verp = new Verp('bounces', 'example.com');
    }

    public function testAHardBounceNamedByItsReturnPathSuppressesTheAddress(): void
    {
        $ada = $this->subscriber('ada@example.org');
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, 'c1', null, $this->newsletter->clock->now()));

        self::assertSame([BounceOutcome::Bounced], $this->handler()->handleMessage($this->dsn('someone-else@example.org', '5.1.1', $this->verp->encodeSigned('d1', self::KEY))));

        self::assertSame(SubscriberStatus::Bounced, $this->newsletter->subscribers->get($ada->id)?->status);
        self::assertSame(DeliveryStatus::Bounced, $this->newsletter->deliveries->get('d1')?->status);
        self::assertTrue($this->newsletter->suppressions->isSuppressed(Site::default(), 'ada@example.org'));
        $event = end($this->newsletter->events->events);
        self::assertInstanceOf(AudienceChanged::class, $event);
        self::assertSame(AudienceEventType::Bounced, $event->type);
    }

    /**
     * Anyone can mail the bounce mailbox a report naming a subscriber's address: only a delivery the bundle signed
     * changes the subscriber.
     */
    public function testAReportThatNamesNoSignedDeliveryIsLeftForReview(): void
    {
        $ada = $this->subscriber('ada@example.org');
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, 'c1', null, $this->newsletter->clock->now()));
        $this->newsletter->events->events = [];

        $signed = $this->verp->encodeSigned('d1', self::KEY);

        foreach (['bounces@example.com', 'bounces+d1@example.com', str_replace('+d1.', '+d2.', $signed), $this->verp->encodeSigned('d1', 'another-key-of-sixteen-bytes'), $this->verp->encodeSigned('d2', self::KEY)] as $deliveredTo) {
            self::assertSame([BounceOutcome::Review], $this->handler()->handleMessage($this->dsn('ada@example.org', '5.1.1', $deliveredTo)), $deliveredTo);
        }

        self::assertSame([BounceOutcome::Review], $this->handler()->handleMessage($this->complaint('ada@example.org', null)));
        self::assertSame([BounceOutcome::Review], $this->handler(false)->handleMessage($this->dsn('ada@example.org', '5.1.1', $signed)));
        self::assertSame(SubscriberStatus::Active, $this->newsletter->subscribers->get($ada->id)?->status);
        self::assertSame(DeliveryStatus::Queued, $this->newsletter->deliveries->get('d1')?->status);
        self::assertFalse($this->newsletter->suppressions->isSuppressed(Site::default(), 'ada@example.org'));
        self::assertSame([], $this->newsletter->events->events);
    }

    public function testAnAbuseReportFindsItsDeliveryByTheReturnPathOfTheMessageItReturns(): void
    {
        $ada = $this->subscriber('ada@example.org');
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, 'c1', null, $this->newsletter->clock->now()));

        self::assertSame([BounceOutcome::Unsubscribed], $this->handler()->handleMessage($this->complaint('someone-else@example.org', '<'.$this->verp->encodeSigned('d1', self::KEY).'>')));
        self::assertSame(SubscriberStatus::Unsubscribed, $this->newsletter->subscribers->get($ada->id)?->status);
    }

    public function testSoftBouncesAreCountedToTheThreshold(): void
    {
        $ada = $this->subscriber('ada@example.org');
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, 'c1', null, $this->newsletter->clock->now()));
        $soft = $this->dsn('ada@example.org', '4.2.2', $this->verp->encodeSigned('d1', self::KEY));
        $this->newsletter->events->events = [];

        self::assertSame([BounceOutcome::Counted], $this->handler()->handleMessage($soft));
        self::assertSame([BounceOutcome::Counted], $this->handler()->handleMessage($soft));
        self::assertFalse($this->newsletter->suppressions->isSuppressed(Site::default(), 'ada@example.org'));
        self::assertSame([], $this->newsletter->events->events);
        self::assertSame([BounceOutcome::Bounced], $this->handler()->handleMessage($soft));
        self::assertSame(SubscriberStatus::Bounced, $this->newsletter->subscribers->get($ada->id)?->status);
    }

    public function testAnAutomaticReplyChangesNothing(): void
    {
        $this->subscriber('ada@example.org');

        self::assertSame([BounceOutcome::Ignored], $this->handler()->handleMessage("From: ada@example.org\r\nTo: bounces@example.com\r\nSubject: Out of office\r\nAuto-Submitted: auto-replied\r\n\r\nI am away."));
    }

    public function testAMessageTheParserDoesNotRecogniseIsIgnoredNotSetAside(): void
    {
        $ada = $this->subscriber('ada@example.org');
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, 'c1', null, $this->newsletter->clock->now()));
        $spam = "From: seller@example.net\r\nTo: {$this->verp->encodeSigned('d1', self::KEY)}\r\nSubject: Cheap watches\r\n\r\nBuy now.";

        self::assertSame([BounceOutcome::Ignored], $this->handler()->handleMessage('not a message'));
        self::assertSame([BounceOutcome::Ignored], $this->handler()->handleMessage($spam));
        self::assertSame(SubscriberStatus::Active, $this->newsletter->subscribers->get($ada->id)?->status);
    }

    public function testProviderEvents(): void
    {
        $ada = $this->subscriber('ada@example.org');
        $bob = $this->subscriber('bob@example.org');
        $carl = $this->subscriber('carl@example.org');
        $this->newsletter->deliveries->create(new Delivery('d1', $bob->id, null, 't', $this->newsletter->clock->now()));

        self::assertSame(BounceOutcome::Complained, $this->handler()->handleEvent(BounceKind::Complaint, 'ada@example.org', null));
        self::assertSame(SubscriberStatus::Complained, $this->newsletter->subscribers->get($ada->id)?->status);
        self::assertSame(BounceOutcome::Bounced, $this->handler()->handleEvent(BounceKind::Hard, 'whatever@example.org', 'd1'));
        self::assertSame(SubscriberStatus::Bounced, $this->newsletter->subscribers->get($bob->id)?->status);
        self::assertSame(BounceOutcome::Unsubscribed, $this->handler()->handleEvent(BounceKind::Feedback, 'carl@example.org', null));
        self::assertSame(SubscriberStatus::Unsubscribed, $this->newsletter->subscribers->get($carl->id)?->status);
        self::assertSame(BounceOutcome::Ignored, $this->handler()->handleEvent(BounceKind::Feedback, 'carl@example.org', null));
        self::assertSame(BounceOutcome::Ignored, $this->handler()->handleEvent(BounceKind::Delivered, 'carl@example.org', null));
        self::assertSame(BounceOutcome::Ignored, $this->handler()->handleEvent(BounceKind::Hard, 'nobody@example.org', null));
        self::assertSame(BounceOutcome::Counted, $this->handler()->handleEvent(BounceKind::Soft, 'carl@example.org', null));
        $events = array_map(static fn (object $event): string => $event instanceof AudienceChanged ? $event->type->value : '', $this->newsletter->events->events);
        self::assertSame(['subscribed', 'confirmed', 'subscribed', 'confirmed', 'subscribed', 'confirmed', 'complained', 'bounced', 'unsubscribed'], $events);
    }

    public function testTheMailboxIsReadAndEachMessageAcknowledgedOrSetAsideForReview(): void
    {
        $ada = $this->subscriber('ada@example.org');
        $this->newsletter->deliveries->create(new Delivery('d1', $ada->id, 'c1', null, $this->newsletter->clock->now()));
        $mailbox = new ScriptedMailbox([
            '7' => $this->dsn('ada@example.org', '5.1.1', $this->verp->encodeSigned('d1', self::KEY)),
            '8' => $this->dsn('ada@example.org', '5.1.1', 'bounces@example.com'),
            '9' => 'nothing',
            '10' => "From: ada@example.org\r\nSubject: Out of office\r\nAuto-Submitted: auto-replied\r\n\r\nI am away.",
        ]);

        self::assertSame(4, new FetchBouncesHandler($mailbox, $this->handler())(new FetchBounces(5)));
        self::assertSame(['7', '9', '10'], $mailbox->acknowledged);
        self::assertSame(['8'], $mailbox->setAside);
        self::assertSame(5, $mailbox->limit);
        self::assertSame(0, new FetchBouncesHandler(new ScriptedMailbox([]), $this->handler())(new FetchBounces(0)));
    }

    public function testTheMailboxIsReadUnderALockRefreshedAtEachMessage(): void
    {
        $store = new RecordingLockStore();
        $mailbox = new ScriptedMailbox(['7' => 'nothing', '9' => 'nothing']);

        self::assertSame(2, new FetchBouncesHandler($mailbox, $this->handler(), new LockFactory($store))(new FetchBounces(5)));
        self::assertSame(['7', '9'], $mailbox->acknowledged);
        self::assertSame([FetchBouncesHandler::LOCK], $store->resources);
        self::assertSame([300.0, 300.0, 300.0], $store->ttls);
        self::assertSame(1, $store->deleted);
    }

    public function testAReadingWhileAnotherHoldsTheLockHandlesNothing(): void
    {
        $locks = new LockFactory(new RecordingLockStore());
        $held = $locks->createLock(FetchBouncesHandler::LOCK);
        self::assertTrue($held->acquire());
        $mailbox = new ScriptedMailbox(['7' => 'nothing']);
        $handler = new FetchBouncesHandler($mailbox, $this->handler(), $locks);

        self::assertSame(0, $handler(new FetchBounces(5)));
        self::assertSame([], $mailbox->acknowledged);

        $held->release();
        self::assertSame(1, $handler(new FetchBounces(5)));
        self::assertSame(['7'], $mailbox->acknowledged);
    }

    public function testTheLockIsReleasedWhenTheMailboxFails(): void
    {
        $store = new RecordingLockStore();
        $locks = new LockFactory($store);
        $mailbox = new class implements BounceMailbox {
            #[Override]
            public function unread(int $limit): iterable
            {
                yield '7' => 'nothing';
            }

            #[Override]
            public function acknowledge(string $id): void
            {
                throw new RuntimeException('The mailbox is gone.');
            }

            #[Override]
            public function setAside(string $id): void
            {
                throw new RuntimeException('The mailbox is gone.');
            }
        };

        try {
            new FetchBouncesHandler($mailbox, $this->handler(), $locks)(new FetchBounces(5));
            self::fail('Expected the failure of the mailbox.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The mailbox is gone.', $runtimeException->getMessage());
        }

        self::assertSame(1, $store->deleted);
        self::assertTrue($locks->createLock(FetchBouncesHandler::LOCK)->acquire());
    }

    private function handler(bool $withVerp = true): BounceHandler
    {
        $authentic = new class implements ReportAuthenticator {
            #[Override]
            public function isAuthentic(Part $message, FeedbackReport $report): bool
            {
                return true;
            }
        };

        return new BounceHandler(new BounceParser(verp: $this->verp, authenticator: $authentic), $this->newsletter->subscribers, $this->newsletter->deliveries, $this->newsletter->suppressions, $this->newsletter->subscriptions, new ConfiguredSite(), $this->newsletter->clock, $withVerp ? $this->verp : null, self::KEY);
    }

    /**
     * An abuse report, vouched for, sent to the plain bounce address, about a message with this return path.
     */
    private function complaint(string $recipient, ?string $returnPath): string
    {
        return implode("\r\n", [
            'From: <feedback@fbl.example.net>',
            'To: <bounces@example.com>',
            'Subject: Abuse report',
            'MIME-Version: 1.0',
            'Content-Type: multipart/report; report-type=feedback-report; boundary="b"',
            '',
            '--b',
            'Content-Type: text/plain',
            '',
            'An abuse report.',
            '--b',
            'Content-Type: message/feedback-report',
            '',
            'Feedback-Type: abuse',
            'Version: 1',
            'Original-Rcpt-To: <'.$recipient.'>',
            '',
            '--b',
            'Content-Type: text/rfc822-headers',
            '',
            ...(null === $returnPath ? [] : ['Return-Path: '.$returnPath]),
            'From: news@example.com',
            'To: '.$recipient,
            'Subject: November news',
            '',
            '--b--',
            '',
        ]);
    }

    private function subscriber(string $email): Subscriber
    {
        $this->newsletter->subscriptions->subscribe($this->newsletter->list('news', false), $email);
        $subscriber = $this->newsletter->subscribers->byEmail(Site::default(), $email);
        self::assertInstanceOf(Subscriber::class, $subscriber);

        return $subscriber;
    }

    private function dsn(string $recipient, string $status, string $deliveredTo): string
    {
        return implode("\r\n", [
            'Delivered-To: '.$deliveredTo,
            'From: MAILER-DAEMON@mx.example.org',
            'To: '.$deliveredTo,
            'Subject: Undelivered Mail Returned to Sender',
            'MIME-Version: 1.0',
            'Content-Type: multipart/report; report-type=delivery-status; boundary="b"',
            '',
            '--b',
            'Content-Type: text/plain',
            '',
            'The message could not be delivered.',
            '--b',
            'Content-Type: message/delivery-status',
            '',
            'Reporting-MTA: dns; mx.example.org',
            '',
            'Final-Recipient: rfc822; '.$recipient,
            'Action: '.(str_starts_with($status, '5') ? 'failed' : 'delayed'),
            'Status: '.$status,
            'Diagnostic-Code: smtp; 550 '.$status.' No such user',
            '',
            '--b--',
            '',
        ]);
    }
}
