<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\NotificationsBundle\Application\Channels;
use Phil\NotificationsBundle\Application\Contract\DigestRuns;
use Phil\NotificationsBundle\Application\Digests;
use Phil\NotificationsBundle\Application\Handler\DigestHandler;
use Phil\NotificationsBundle\Application\Handler\PurgeNotificationsHandler;
use Phil\NotificationsBundle\Application\Message\SendDigest;
use Phil\NotificationsBundle\Application\Message\SendDigests;
use Phil\NotificationsBundle\Application\Message\SendNotification;
use Phil\NotificationsBundle\Application\NotificationType;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;
use Phil\NotificationsBundle\Application\Preferences\RecipientSettings;
use Phil\NotificationsBundle\Application\RenderedNotification;
use Phil\NotificationsBundle\Application\Retention;
use Phil\NotificationsBundle\Domain\Contract\NotificationRepository;
use Phil\NotificationsBundle\Domain\Model\Notification;
use Phil\NotificationsBundle\Tests\Unit\Fixture\BatchingSender;
use Phil\NotificationsBundle\Tests\Unit\Fixture\CountingPurges;
use Phil\NotificationsBundle\Tests\Unit\Fixture\Directory;
use Phil\NotificationsBundle\Tests\Unit\Fixture\RecordingBus;
use Phil\NotificationsBundle\Tests\Unit\Fixture\RecordingDigests;
use Phil\NotificationsBundle\Tests\Unit\Fixture\Runs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Messenger\Exception\RecoverableMessageHandlingException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Component\RateLimiter\Exception\RateLimitExceededException;
use Symfony\Component\RateLimiter\RateLimit;

#[CoversClass(Digests::class)]
#[CoversClass(DigestHandler::class)]
#[CoversClass(Retention::class)]
#[CoversClass(PurgeNotificationsHandler::class)]
final class DigestsTest extends TestCase
{
    private Kit $kit;

    private RecordingDigests $sender;

    protected function setUp(): void
    {
        $this->kit = new Kit(
            new NotificationType('comment.replied', [Channels::SITE, Channels::EMAIL]),
            new NotificationType('comment.liked', [Channels::SITE, Channels::EMAIL]),
            new NotificationType('site.only'),
            new NotificationType('order.shipped', [Channels::SITE, Channels::EMAIL], digest: false),
        );
        $this->sender = new RecordingDigests();
    }

    public function testADigestHoldsTheUnreadNotificationsOfTheWindowOldestFirst(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily, locale: 'fr');
        $this->keep('old', '42', '-25 hours');
        $this->keep('first', '42', '-23 hours');
        $this->keep('second', '42', '-1 hour');
        $this->keep('read', '42', '-2 hours')->markRead(new DateTimeImmutable());

        self::assertTrue($this->digests()->send('42', DigestFrequency::Daily));
        self::assertCount(1, $this->sender->sent);
        [$contact, $frequency, $notifications, $locale] = $this->sender->sent[0];
        self::assertSame('ada@example.test', $contact instanceof Recipient ? $contact->getEmail() : null);
        self::assertSame(DigestFrequency::Daily, $frequency);
        self::assertSame('fr', $locale);
        self::assertSame(['first', 'second'], array_map(static fn (RenderedNotification $n): string => $n->notification->id, $notifications));
        self::assertSame(' a répondu à ', $notifications[0]->title);
        self::assertSame([], $this->kit->repository->undigested('42', new DateTimeImmutable('2026-11-07 12:00 UTC'), 10));
        self::assertFalse($this->digests()->send('42', DigestFrequency::Daily));
    }

    public function testADigestHoldsUpToTheLimit(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Weekly);
        $this->keep('a', '42', '-6 days');
        $this->keep('b', '42', '-5 days');
        $this->keep('c', '42', '-4 days');

        self::assertTrue($this->digests(2)->send('42', DigestFrequency::Weekly));
        self::assertCount(2, $this->sender->sent[0][2]);
        self::assertSame(1, $this->sender->sent[0][4]);
        self::assertTrue($this->digests(2)->send('42', DigestFrequency::Weekly));
        self::assertSame(0, $this->sender->sent[1][4]);
        self::assertSame('c', $this->sender->sent[1][2][0]->notification->id);
    }

    public function testNoDigestForAnotherFrequencyNoAddressOrNothingNew(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->kit->preferences->settings['43'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-1 hour');
        $this->keep('b', '43', '-1 hour');

        self::assertFalse($this->digests()->send('42', DigestFrequency::Weekly));
        self::assertFalse($this->digests()->send('42', DigestFrequency::Never));
        self::assertFalse($this->digests()->send('43', DigestFrequency::Daily));
        self::assertFalse($this->digests()->send('44', DigestFrequency::Daily));
        self::assertSame([], $this->sender->sent);
        self::assertCount(1, $this->kit->repository->undigested('43', new DateTimeImmutable('2026-11-01'), 10));
    }

    public function testTheRecipientWithAnAddressButNothingGetsNoDigest(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);

        self::assertFalse($this->digests()->send('42', DigestFrequency::Daily));
    }

    /**
     * The recipient has a phone number and no email address yet.
     */
    public function testADigestThatDoesNotLeaveKeepsItsNotificationsForTheNextOne(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-1 hour');
        $this->sender->leaves = false;

        self::assertFalse($this->digests()->send('42', DigestFrequency::Daily));
        self::assertSame(0, $this->digests()->sweep(DigestFrequency::Daily));

        $this->sender->leaves = true;
        self::assertSame(1, $this->digests()->sweep(DigestFrequency::Daily));
        self::assertSame(['a'], $this->held(0));
    }

    public function testASweepSendsTheRecipientsOfItsFrequency(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->kit->preferences->settings['43'] = new RecipientSettings(DigestFrequency::Weekly);
        $this->kit->preferences->settings['45'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-1 hour');
        $this->keep('b', '43', '-1 hour');
        $this->keep('c', '44', '-1 hour');
        $this->keep('d', '45', '-1 hour');

        self::assertSame(1, $this->digests()->sweep(DigestFrequency::Daily), '42 and 45 chose a daily digest, and the directory has no address for 45');
        self::assertCount(1, $this->sender->sent);
        self::assertSame('a', $this->sender->sent[0][2][0]->notification->id);
        self::assertSame(0, $this->digests()->sweep(DigestFrequency::Never));
    }

    public function testASweepGoesThroughEveryPage(): void
    {
        for ($i = 0; $i < Digests::PAGE + 1; ++$i) {
            $recipient = \sprintf('r%03d', $i);
            $this->kit->preferences->settings[$recipient] = new RecipientSettings(DigestFrequency::Daily);
            $this->keep('n'.$i, $recipient, '-1 hour');
        }

        $bus = new RecordingBus();

        self::assertSame(Digests::PAGE + 1, $this->digests(bus: $bus)->sweep(DigestFrequency::Daily));
        self::assertCount(Digests::PAGE + 1, $bus->messages);
        self::assertEquals(new SendDigest('r200', DigestFrequency::Daily, $this->kit->clock->now()->modify('-1 day')), $bus->messages[200]);
        self::assertSame([], $this->sender->sent);
    }

    public function testTheDigestsOfAPageLeaveInOneBatch(): void
    {
        for ($i = 0; $i < Digests::PAGE + 2; ++$i) {
            $recipient = \sprintf('r%03d', $i);
            $this->kit->preferences->settings[$recipient] = new RecipientSettings(1 === $i ? DigestFrequency::Weekly : DigestFrequency::Daily);
            $this->keep('n'.$i, $recipient, '-1 hour');
        }

        $transport = new BatchingSender();

        self::assertSame(Digests::PAGE + 1, $this->digests(bus: $transport->bus())->sweep(DigestFrequency::Daily));
        self::assertSame([Digests::PAGE - 1, 2], $transport->sizes(), 'A recipient of another frequency gets nothing.');
        self::assertEquals(new SendDigest('r201', DigestFrequency::Daily, $this->kit->clock->now()->modify('-1 day')), array_last($transport->messages()));
    }

    public function testTheHandlersCallTheDigests(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-1 hour');
        $handler = new DigestHandler($this->digests());

        $handler->send(new SendDigest('42', DigestFrequency::Daily));
        self::assertCount(1, $this->sender->sent);

        $this->keep('b', '42', '-1 hour');
        $handler->sweep(new SendDigests(DigestFrequency::Daily));
        self::assertSame(2, $this->sender->count());
    }

    public function testATransportPastItsRateLimitHasMessengerRetryTheDigestOrTheSweepWithTheLimitersDelay(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-1 hour');
        $handler = new DigestHandler($this->digests());

        foreach ([static fn () => $handler->send(new SendDigest('42', DigestFrequency::Daily)), static fn () => $handler->sweep(new SendDigests(DigestFrequency::Daily))] as $handle) {
            $this->sender->failure = new RateLimitExceededException(new RateLimit(0, new DateTimeImmutable('+1 hour'), false, 10));

            try {
                $handle();
                self::fail('Expected a recoverable failure.');
            } catch (RecoverableMessageHandlingException $recoverable) {
                self::assertGreaterThan(3_598_000, $recoverable->getRetryDelay());
                self::assertLessThanOrEqual(3_600_000, $recoverable->getRetryDelay());
                self::assertInstanceOf(RateLimitExceededException::class, $recoverable->getPrevious());
                self::assertSame(0, $recoverable->getCode());
                self::assertSame('The rate limit of the mail transport is exceeded.', $recoverable->getMessage());
            }
        }

        self::assertSame([], $this->sender->sent);
        $this->sender->failure = new RateLimitExceededException(new RateLimit(0, new DateTimeImmutable('-1 minute'), false, 10));

        try {
            $handler->send(new SendDigest('42', DigestFrequency::Daily));
            self::fail('Expected a recoverable failure.');
        } catch (RecoverableMessageHandlingException $recoverableMessageHandlingException) {
            self::assertSame(0, $recoverableMessageHandlingException->getRetryDelay());
        }

        $handler->send(new SendDigest('42', DigestFrequency::Daily));
        self::assertSame(1, $this->sender->count());
    }

    public function testOfTwoDigestsBuiltAtOnceEachNotificationGoesInOne(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-2 hours');
        $this->keep('b', '42', '-1 hour');
        $repository = new CountingPurges($this->kit->repository);
        $repository->rivalMarks = ['a'];

        self::assertTrue($this->digests(repository: $repository)->send('42', DigestFrequency::Daily));
        self::assertSame(['b'], array_map(static fn (RenderedNotification $n): string => $n->notification->id, $this->sender->sent[0][2]));

        $this->kit->repository->unmarkDigested('42', ['a', 'b']);
        $repository->rivalMarks = ['a', 'b'];

        self::assertFalse($this->digests(repository: $repository)->send('42', DigestFrequency::Daily));
        self::assertCount(1, $this->sender->sent);
    }

    public function testANotificationReadWhileItsDigestIsBuiltIsLeftOut(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-2 hours');
        $this->keep('b', '42', '-1 hour');
        $repository = new CountingPurges($this->kit->repository);
        $repository->afterReading = fn (): bool => $this->kit->repository->markRead('42', 'a', $this->kit->clock->now());

        self::assertTrue($this->digests(repository: $repository)->send('42', DigestFrequency::Daily));
        self::assertSame(['b'], $this->held(0));
    }

    public function testADigestThatFailsGivesItsNotificationsBack(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-1 hour');
        $this->sender->failure = new RuntimeException('The transport refused the digest.');

        try {
            $this->digests()->send('42', DigestFrequency::Daily);
            self::fail('Expected the failure of the transport.');
        } catch (RuntimeException $runtimeException) {
            self::assertSame('The transport refused the digest.', $runtimeException->getMessage());
        }

        self::assertTrue($this->digests()->send('42', DigestFrequency::Daily));
        self::assertSame('a', $this->sender->sent[0][2][0]->notification->id);
    }

    public function testADigestTriedAgainStillHoldsTheNotificationsOfItsSweep(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-23 hours -59 minutes');
        $bus = new RecordingBus();
        $handler = new DigestHandler($this->digests(bus: $bus));
        $handler->sweep(new SendDigests(DigestFrequency::Daily));
        [$message] = $bus->messages;
        self::assertInstanceOf(SendDigest::class, $message);
        $this->sender->failure = new RuntimeException('The transport refused the digest.');

        try {
            $handler->send($message);
            self::fail('Expected the failure of the transport.');
        } catch (RuntimeException) {
        }

        $this->kit->clock->modify('+2 hours');
        $handler->send($message);

        self::assertCount(1, $this->sender->sent);
        self::assertSame('a', $this->sender->sent[0][2][0]->notification->id);
    }

    public function testADigestTriedAgainStillLeavesOutWhatWasReadOrTurnedOffMeanwhile(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $since = $this->kit->clock->now()->modify('-1 day');
        $this->keep('read', '42', '-23 hours')->markRead(new DateTimeImmutable());

        self::assertFalse($this->digests()->send('42', DigestFrequency::Daily, $since));

        $this->keep('a', '42', '-23 hours');
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Never);

        self::assertFalse($this->digests()->send('42', DigestFrequency::Daily, $since));
        self::assertFalse($this->digests()->send('42', DigestFrequency::Never, $since));
        self::assertSame(0, $this->digests()->sweep(DigestFrequency::Never, $since));
    }

    public function testASweepTriedAgainLooksBackToTheSameInstantWithOrWithoutABus(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-23 hours -59 minutes');
        $since = $this->kit->clock->now()->modify('-1 day');
        $this->kit->clock->modify('+2 hours');
        $bus = new RecordingBus();

        new DigestHandler($this->digests(bus: $bus))->sweep(new SendDigests(DigestFrequency::Daily, $since));
        self::assertEquals([new SendDigest('42', DigestFrequency::Daily, $since)], $bus->messages);

        new DigestHandler($this->digests())->sweep(new SendDigests(DigestFrequency::Daily, $since));
        self::assertCount(1, $this->sender->sent);
    }

    public function testADigestLeavesOutWhatTheRecipientGetsNoEmailFor(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily, optOuts: ['comment.liked:email', 'comment.replied:web_push']);
        $this->keep('no-email', '42', '-4 hours', 'site.only');
        $this->keep('refused', '42', '-3 hours', 'comment.liked');
        $this->keep('undeclared', '42', '-2 hours', 'gone.type');
        $this->keep('emailed', '42', '-1 hour');

        self::assertTrue($this->digests(1)->send('42', DigestFrequency::Daily));
        self::assertSame(['emailed'], $this->held(0), 'What is left out takes no place in the limit.');
        self::assertSame(0, $this->sender->sent[0][4], 'What is left out is not said to wait either.');
        self::assertFalse($this->digests()->send('42', DigestFrequency::Daily));
    }

    public function testATypeEmailedAtOnceIsNotEmailedAgainByTheDigest(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->kit->dispatcher()->deliver(new SendNotification('order.shipped', ['42']), '42');
        self::assertCount(1, $this->kit->notifier->sent);

        self::assertFalse($this->digests()->send('42', DigestFrequency::Daily));

        $this->keep('held', '42', '-1 hour');

        self::assertTrue($this->digests(1)->send('42', DigestFrequency::Daily));
        self::assertSame(['held'], $this->held(0));
    }

    public function testADigestHoldsEveryTypeTheRecipientGetsByEmail(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-2 hours');
        $this->keep('b', '42', '-1 hour', 'comment.liked');

        self::assertTrue($this->digests()->send('42', DigestFrequency::Daily));
        self::assertSame(['a', 'b'], $this->held(0));
    }

    public function testARecipientWhoRefusesEveryEmailGetsNoDigest(): void
    {
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily, optOuts: ['*:email']);
        $this->keep('a', '42', '-1 hour');

        self::assertFalse($this->digests()->send('42', DigestFrequency::Daily));
    }

    public function testTheSweepAfterAnOutageTakesUpTheDaysMissed(): void
    {
        $runs = new Runs();
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('before-the-first', '42', '-25 hours');
        $this->keep('a', '42', '-1 hour');

        self::assertSame(1, $this->digests(runs: $runs)->sweep(DigestFrequency::Daily));
        self::assertSame(['a'], $this->held(0));
        self::assertEquals(['daily' => $this->kit->clock->now()], $runs->covered);

        $this->kit->clock->modify('+4 days');
        $this->keep('day-2', '42', '-71 hours');
        $this->keep('day-3', '42', '-47 hours');

        self::assertSame(1, $this->digests(runs: $runs)->sweep(DigestFrequency::Daily, $this->kit->clock->now()->modify('-1 day')));
        self::assertSame(['day-2', 'day-3'], $this->held(1));
        self::assertSame(0, $this->digests(runs: $runs)->sweep(DigestFrequency::Daily));
    }

    public function testTheWindowHoldsWhenTheLastSweepIsMoreRecent(): void
    {
        $runs = new Runs();
        $runs->covered = ['daily' => $this->kit->clock->now()->modify('-1 hour')];
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-23 hours');

        self::assertSame(1, $this->digests(runs: $runs)->sweep(DigestFrequency::Daily));
    }

    public function testEachFrequencyTakesUpItsOwnOutageAndNeverRecordsNothing(): void
    {
        $runs = new Runs();
        $runs->covered = ['daily' => $this->kit->clock->now()->modify('-30 days'), 'weekly' => $this->kit->clock->now()->modify('-14 days')];
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Weekly);
        $this->keep('three-weeks', '42', '-21 days');
        $this->keep('ten-days', '42', '-10 days');
        $bus = new RecordingBus();

        self::assertSame(0, $this->digests(bus: $bus, runs: $runs)->sweep(DigestFrequency::Never));
        self::assertSame(1, $this->digests(bus: $bus, runs: $runs)->sweep(DigestFrequency::Weekly));
        self::assertEquals([new SendDigest('42', DigestFrequency::Weekly, $this->kit->clock->now()->modify('-14 days'))], $bus->messages);
        self::assertEquals(['daily' => $this->kit->clock->now()->modify('-30 days'), 'weekly' => $this->kit->clock->now()], $runs->covered);
    }

    public function testASweepThatFailsIsNotRecorded(): void
    {
        $runs = new Runs();
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-1 hour');
        $this->sender->failure = new RuntimeException('Refused.');

        try {
            $this->digests(runs: $runs)->sweep(DigestFrequency::Daily);
            self::fail('The failure of the sender goes up.');
        } catch (RuntimeException) {
            self::assertSame([], $runs->covered);
        }
    }

    public function testTheSweepIsRecordedFromItsStart(): void
    {
        $runs = new Runs();
        $startedAt = $this->kit->clock->now();
        $this->kit->preferences->settings['42'] = new RecipientSettings(DigestFrequency::Daily);
        $this->keep('a', '42', '-1 hour');
        $this->sender->during = fn () => $this->kit->clock->sleep(60);

        self::assertSame(1, $this->digests(runs: $runs)->sweep(DigestFrequency::Daily));
        self::assertEquals(['daily' => $startedAt], $runs->covered);
    }

    public function testTheRetentionPurgesInBatches(): void
    {
        $this->keep('read-old', '42', '-91 days')->markRead(new DateTimeImmutable());
        $this->keep('read-new', '42', '-89 days')->markRead(new DateTimeImmutable());
        $this->keep('unread-old', '42', '-366 days');
        $this->keep('unread-new', '42', '-364 days');
        $this->keep('archived-old', '42', '-100 days')->archive();

        self::assertSame(3, new Retention($this->kit->repository, $this->kit->clock, 90, 365, 1, 10)->purge());
        self::assertSame(['read-new', 'unread-new'], $this->ids());
    }

    public function testTheRetentionStopsAfterItsBatches(): void
    {
        foreach (['a', 'b', 'c', 'd', 'e'] as $id) {
            $this->keep($id, '42', '-400 days');
        }

        self::assertSame(4, new Retention($this->kit->repository, $this->kit->clock, 90, 365, 2, 2)->purge());
        self::assertCount(1, $this->ids());
        self::assertSame(1, new Retention($this->kit->repository, $this->kit->clock, 90, 365, 2, 2)->purge());
    }

    public function testTheRetentionHasDefaults(): void
    {
        $this->keep('a', '42', '-366 days');
        $this->keep('b', '42', '-364 days');
        $this->keep('c', '42', '-91 days')->markRead(new DateTimeImmutable());
        $this->keep('d', '42', '-89 days')->markRead(new DateTimeImmutable());

        new PurgeNotificationsHandler(new Retention($this->kit->repository, $this->kit->clock, 90, 365))();

        self::assertSame(['b', 'd'], $this->ids());
        self::assertSame([1000, 100], [Retention::BATCH, Retention::BATCHES]);
    }

    public function testTheRetentionStopsAtTheFirstShortBatch(): void
    {
        $repository = new CountingPurges($this->kit->repository);
        $this->keep('a', '42', '-400 days');
        $this->keep('b', '42', '-400 days');
        $this->keep('c', '42', '-400 days');

        self::assertSame(3, new Retention($repository, $this->kit->clock, 90, 365, 2, 10)->purge());
        self::assertSame(2, $repository->purges);
    }

    /**
     * @return list<string>
     */
    private function ids(): array
    {
        $ids = array_map(static fn (Notification $n): string => $n->id, $this->kit->repository->latest('42', 50));
        sort($ids);

        return $ids;
    }

    /**
     * @return list<string>
     */
    private function held(int $digest): array
    {
        return array_map(static fn (RenderedNotification $n): string => $n->notification->id, $this->sender->sent[$digest][2]);
    }

    private function keep(string $id, string $recipient, string $ago, string $type = 'comment.replied'): Notification
    {
        return $this->kit->repository->record(new Notification($id, $type, $recipient, null, $this->kit->clock->now()->modify($ago)), false);
    }

    /**
     * @param positive-int $limit
     */
    private function digests(int $limit = 50, ?MessageBusInterface $bus = null, ?NotificationRepository $repository = null, ?DigestRuns $runs = null): Digests
    {
        return new Digests($repository ?? $this->kit->repository, $this->kit->preferences, $this->kit->types, new Directory(), $this->kit->renderer(), $this->sender, $this->kit->clock, $limit, $bus, $runs);
    }
}
