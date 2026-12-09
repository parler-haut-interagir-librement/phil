<?php

declare(strict_types=1);

namespace Phil\PrivacyBundle\Tests\Unit\Application\GuestRequest;

use Closure;
use LogicException;
use Override;
use Phil\PrivacyBundle\Application\Contract\RectificationInbox;
use Phil\PrivacyBundle\Application\Export\ExportPackage;
use Phil\PrivacyBundle\Application\Export\PlainExportReadme;
use Phil\PrivacyBundle\Application\GuestRequest\EmailGuestSubjects;
use Phil\PrivacyBundle\Application\GuestRequest\GuestRequests;
use Phil\PrivacyBundle\Application\SubjectErasure;
use Phil\PrivacyBundle\Application\SubjectExport;
use Phil\PrivacyBundle\Domain\Exception\InvalidPrivacyValue;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRectification;
use Phil\PrivacyBundle\Domain\GuestRequest\GuestRequestKind;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\ExpiringLockStore;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\MemoryGuestRequests;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\MessageLogger;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\RecordingLinkSender;
use Phil\PrivacyBundle\Tests\Unit\Application\Fixture\RecordingRectificationInbox;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

#[CoversClass(GuestRequests::class)]
final class GuestRectificationRequestsTest extends TestCase
{
    private MemoryGuestRequests $store;

    private RecordingLinkSender $sender;

    private RecordingRectificationInbox $inbox;

    private MockClock $clock;

    private LockFactory $locks;

    private MessageLogger $logger;

    protected function setUp(): void
    {
        $this->store = new MemoryGuestRequests();
        $this->sender = new RecordingLinkSender();
        $this->inbox = new RecordingRectificationInbox();
        $this->clock = new MockClock('2026-12-09T12:00:00Z');
        $this->locks = new LockFactory(new InMemoryStore());
        $this->logger = new MessageLogger();
    }

    public function testTheCorrectionOfTheVerifiedAddressGoesToTheInboxAndTheLinkWorksOnce(): void
    {
        $guests = $this->guests($this->inbox);
        self::assertTrue($guests->acceptsRectifications());
        $guests->submit(GuestRequestKind::Rectification, 'a@example.org', 'client');
        [$request, $token] = $this->sender->sent[0];
        $this->clock->sleep(120);

        self::assertNull($guests->access($request->id, $token), 'A rectification link does not export.');
        self::assertTrue($guests->rectify($request->id, $token, 'My name is Éloïse.'));

        self::assertCount(1, $this->inbox->received);
        $received = $this->inbox->received[0];
        self::assertSame($request->id, $received->requestId);
        self::assertSame('a@example.org', $received->email);
        self::assertSame('My name is Éloïse.', $received->correction);
        self::assertEquals($request->requestedAt, $received->requestedAt);
        self::assertEquals($this->clock->now(), $received->confirmedAt);
        self::assertNull($this->store->find($request->id));
        self::assertFalse($guests->rectify($request->id, $token, 'Again.'));
        self::assertCount(1, $this->inbox->received);
        self::assertSame('Request without an account {id} handed to the rectification inbox.', $this->logger->messages[1]);
        self::assertSame(['id' => $request->id], $this->logger->contexts[1], 'The words of the person are never logged.');
    }

    public function testAnAccessOrErasureLinkDoesNotRectify(): void
    {
        $guests = $this->guests($this->inbox);
        $guests->submit(GuestRequestKind::Erasure, 'a@example.org', 'client');
        [$request, $token] = $this->sender->sent[0];

        self::assertFalse($guests->rectify($request->id, $token, 'My name is Éloïse.'));
        self::assertSame([], $this->inbox->received);
        self::assertNotNull($this->store->find($request->id));
        self::assertFalse($guests->rectify($request->id, 'wrong', 'My name is Éloïse.'));
    }

    public function testAnEmptyCorrectionKeepsTheRequestForTheSameLink(): void
    {
        $guests = $this->guests($this->inbox);
        $guests->submit(GuestRequestKind::Rectification, 'a@example.org', 'client');
        [$request, $token] = $this->sender->sent[0];

        try {
            $guests->rectify($request->id, $token, '   ');
            self::fail('An empty correction must be refused.');
        } catch (InvalidPrivacyValue) {
            self::assertNotNull($this->store->find($request->id));
            self::assertTrue($this->locks->createLock('phil_privacy.guest.'.$request->id)->acquire(), 'The lock is released.');
        }
    }

    public function testWithoutAnInboxNoRectificationIsTaken(): void
    {
        $guests = $this->guests(null);
        self::assertFalse($guests->acceptsRectifications());

        try {
            $guests->submit(GuestRequestKind::Rectification, 'a@example.org', 'client');
            self::fail('No link may lead to a rectification nothing takes.');
        } catch (LogicException $logicException) {
            self::assertSame('No RectificationInbox takes the rectifications asked without an account.', $logicException->getMessage());
        }

        self::assertSame([], array_column($this->sender->sent, 1), 'No link is sent.');

        $this->guests($this->inbox)->submit(GuestRequestKind::Rectification, 'a@example.org', 'client');
        [$request, $token] = $this->sender->sent[0];
        self::assertFalse($guests->rectify($request->id, $token, 'My name is Éloïse.'));
        self::assertNotNull($this->store->find($request->id));
    }

    public function testARectificationWhoseLockWasTakenOverKeepsTheRequest(): void
    {
        $this->locks = new LockFactory(new ExpiringLockStore($this->clock));
        $id = null;
        $inbox = new readonly class(function () use (&$id): void {
            $this->clock->sleep(GuestRequests::LOCK_TTL + 1);
            self::assertTrue($this->locks->createLock('phil_privacy.guest.'.$id, GuestRequests::LOCK_TTL, false)->acquire());
        }) implements RectificationInbox {
            public function __construct(private Closure $onReceive)
            {
            }

            #[Override]
            public function receive(GuestRectification $rectification): void
            {
                ($this->onReceive)();
            }
        };
        $guests = $this->guests($inbox);
        $guests->submit(GuestRequestKind::Rectification, 'a@example.org', 'client');
        [$request, $token] = $this->sender->sent[0];
        $id = $request->id;
        $this->clock->sleep(-GuestRequests::LOCK_TTL - 1);

        self::assertFalse($guests->rectify($request->id, $token, 'My name is Éloïse.'));
        self::assertNotNull($this->store->find($request->id));
    }

    private function guests(?RectificationInbox $inbox): GuestRequests
    {
        $limits = new InMemoryStorage();

        return new GuestRequests(
            $this->store,
            $this->sender,
            new EmailGuestSubjects(),
            new SubjectExport([]),
            new SubjectErasure([]),
            new ExportPackage(new PlainExportReadme(), $this->clock),
            $this->locks,
            $this->clock,
            new RateLimiterFactory(['id' => 'client', 'policy' => 'sliding_window', 'limit' => 5, 'interval' => '1 hour'], $limits),
            new RateLimiterFactory(['id' => 'address', 'policy' => 'sliding_window', 'limit' => 3, 'interval' => '1 day'], $limits),
            'secret',
            'PT1H',
            $this->logger,
            null,
            $inbox,
        );
    }
}
