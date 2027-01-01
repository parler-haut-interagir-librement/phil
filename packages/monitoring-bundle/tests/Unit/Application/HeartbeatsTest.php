<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\MonitoringBundle\Application\Check\HeartbeatsCheck;
use Phil\MonitoringBundle\Application\DeadManSwitch;
use Phil\MonitoringBundle\Application\Heartbeats;
use Phil\MonitoringBundle\Domain\Contract\HeartbeatStore;
use Phil\MonitoringBundle\Domain\Status\HealthStatus;
use Phil\MonitoringBundle\Domain\Status\HeartbeatState;
use Phil\MonitoringBundle\Domain\ValueObject\ExpectedTask;
use Phil\MonitoringBundle\Domain\ValueObject\HeartbeatStatus;
use Phil\MonitoringBundle\Tests\Unit\Support\ExpiringLockStore;
use Phil\MonitoringBundle\Tests\Unit\Support\FlakyNotifier;
use Phil\MonitoringBundle\Tests\Unit\Support\HookedHeartbeats;
use Phil\MonitoringBundle\Tests\Unit\Support\InMemoryHeartbeats;
use Phil\MonitoringBundle\Tests\Unit\Support\RecordingAdminNotifier;
use Phil\MonitoringBundle\Tests\Unit\Support\RecordingChannel;
use Phil\MonitoringBundle\Tests\Unit\Support\RecordingLogger;
use Phil\MonitoringBundle\Tests\Unit\Support\RecordingNotifier;
use Phil\MonitoringBundle\Tests\Unit\Support\ScriptedLockStore;
use Phil\MonitoringBundle\Tests\Unit\Support\SlowNotifier;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Stringable;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Lock\Exception\LockStorageException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\InMemoryStore;
use Symfony\Component\Notifier\AdminRecipientsProviderInterface;
use Symfony\Component\Notifier\Exception\LogicException;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\Notifier;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\Recipient;
use Symfony\Component\Notifier\Recipient\RecipientInterface;
use Throwable;

#[CoversClass(Heartbeats::class)]
#[CoversClass(DeadManSwitch::class)]
#[CoversClass(HeartbeatsCheck::class)]
final class HeartbeatsTest extends TestCase
{
    private MockClock $clock;

    private InMemoryHeartbeats $store;

    private Heartbeats $heartbeats;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-11-08 10:00:00 UTC');
        $this->store = new InMemoryHeartbeats();
        $this->heartbeats = new Heartbeats([new ExpectedTask('backup', 3600), new ExpectedTask('report', 60, 30)], $this->store, $this->clock);
    }

    public function testOnlyADeclaredTaskBeats(): void
    {
        self::assertTrue($this->heartbeats->beat('backup'));
        self::assertFalse($this->heartbeats->beat('unknown'));
        self::assertEquals(['backup' => new DateTimeImmutable('2026-11-08 10:00:00 UTC')], $this->store->beats);
    }

    /**
     * @param int $ahead the seconds the beat kept is ahead of this server
     */
    #[TestWith([-1, false, false])]
    #[TestWith([0, false, false])]
    #[TestWith([1, true, false])]
    #[TestWith([60, true, false])]
    #[TestWith([61, false, true])]
    #[TestWith([86400, false, true])]
    public function testABeatOfAServerBehindDoesNotReplaceALaterOneUnlessTheClocksDisagree(int $ahead, bool $kept, bool $warned): void
    {
        $now = $this->clock->now();
        $other = $now->setTimestamp($now->getTimestamp() + $ahead);
        $this->store->beat('backup', $other);
        $logger = new RecordingLogger();

        self::assertTrue(new Heartbeats([new ExpectedTask('backup', 3600)], $this->store, $this->clock, $logger)->beat('backup'));
        self::assertEquals($kept ? $other : $now, $this->store->beats['backup']);
        self::assertSame($warned ? [['warning', 'The last beat of the scheduled task {task} is {seconds} s ahead of this clock: check the clocks of the servers.', ['task' => 'backup', 'seconds' => $ahead]]] : [], $logger->logs);

        $this->store->beat('backup', $other);
        self::assertTrue($this->heartbeats->beat('backup'), 'Without a logger.');
        self::assertEquals($kept ? $other : $now, $this->store->beats['backup']);
    }

    public function testEveryTaskStandsInTheOrderOfTheConfiguration(): void
    {
        $this->heartbeats->beat('report');
        $this->clock->modify('+91 seconds');

        $statuses = $this->heartbeats->statuses();

        self::assertSame(['backup', 'report'], array_map(static fn (HeartbeatStatus $status): string => $status->task, $statuses));
        self::assertSame([HeartbeatState::Never, HeartbeatState::Late], array_map(static fn (HeartbeatStatus $status): HeartbeatState => $status->state, $statuses));
        self::assertEquals(new DateTimeImmutable('2026-11-08 10:01:30 UTC'), $statuses[1]->dueBy);
    }

    public function testALateTaskIsAlertedOnceUntilItBeatsAgain(): void
    {
        $notifier = new RecordingNotifier();
        $switch = new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), $notifier, ['chat/slack'], Notification::IMPORTANCE_HIGH);
        $this->heartbeats->beat('backup');
        $this->heartbeats->beat('report');

        self::assertSame([], $switch->watch());

        $this->clock->modify('+2 minutes');
        self::assertSame(['report'], $switch->watch());
        self::assertSame([], $switch->watch());
        self::assertSame(1, $notifier->count());

        [$notification, $recipients] = $notifier->sent[0];
        self::assertSame('Scheduled task "report" is late', $notification->getSubject());
        self::assertSame('It was expected to run again by 2026-11-08T10:01:30+00:00.', $notification->getContent());
        self::assertSame(Notification::IMPORTANCE_HIGH, $notification->getImportance());
        self::assertSame(['chat/slack'], $notification->getChannels(new Recipient('ops@example.com')));
        self::assertSame([], $recipients);

        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');
        self::assertSame(['report'], $switch->watch());
        self::assertSame(2, $notifier->count());
    }

    public function testTheAlertGoesToTheAdminRecipients(): void
    {
        $admin = new Recipient('ops@example.com');
        $notifier = new RecordingAdminNotifier([$admin]);
        $switch = new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), $notifier, ['email']);
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        $switch->watch();

        self::assertSame([$admin], $notifier->sent[0][1]);
        self::assertSame(Notification::IMPORTANCE_URGENT, $notifier->sent[0][0]->getImportance());
    }

    public function testTheAlertGoesToTheRecipientsOfTheProvider(): void
    {
        $admin = new Recipient('ops@example.com');
        $notifier = new RecordingNotifier();
        $logger = new RecordingLogger();
        $switch = new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), $notifier, ['email'], logger: $logger, adminRecipients: new RecordingAdminNotifier([$admin]));
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame(['report'], $switch->watch());
        self::assertSame([$admin], $notifier->sent[0][1]);
        self::assertSame([], $logger->logs);
    }

    public function testTheProviderTakesPrecedenceOverTheNotifier(): void
    {
        $admin = new Recipient('ops@example.com');
        $notifier = new RecordingAdminNotifier([new Recipient('other@example.com')]);
        $switch = new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), $notifier, ['email'], adminRecipients: new RecordingAdminNotifier([$admin]));
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        $switch->watch();

        self::assertSame([$admin], $notifier->sent[0][1]);
    }

    public function testAnAlertWithoutAdminRecipientOnAChannelThatNeedsOneIsLogged(): void
    {
        foreach ([[['email'], 'email'], [['chat/slack', 'email/ses'], 'email/ses'], [['sms'], 'sms']] as [$channels, $unreached]) {
            foreach ([null, new RecordingAdminNotifier([])] as $provider) {
                $store = new InMemoryHeartbeats();
                $heartbeats = new Heartbeats([new ExpectedTask('report', 60, 30)], $store, $this->clock);
                $notifier = new RecordingNotifier();
                $logger = new RecordingLogger();
                $switch = new DeadManSwitch($heartbeats, $store, new LockFactory(new InMemoryStore()), $notifier, $channels, logger: $logger, adminRecipients: $provider);
                $heartbeats->beat('report');
                $this->clock->modify('+2 minutes');

                self::assertSame(['report'], $switch->watch(), implode(',', $channels));
                self::assertSame(array_map(static fn (string $channel): array => [[$channel], []], $channels), array_map(static fn (array $sent): array => [$sent[0]->getChannels(new Recipient('any@example.com')), $sent[1]], $notifier->sent));
                self::assertTrue($store->isLastBeatAlerted('report'));
                self::assertSame([['warning', 'The alert of the scheduled task {task} has no admin recipient: its email or sms channel reached no one.', ['task' => 'report', 'channel' => $unreached]]], $logger->logs);
            }
        }
    }

    public function testAnAlertWithoutAdminRecipientOnChannelsThatNeedNoneIsNotLogged(): void
    {
        $notifier = new RecordingNotifier();
        $logger = new RecordingLogger();
        $switch = new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), $notifier, ['chat/slack', 'chat/email', 'push', 'emails'], logger: $logger);
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame(['report'], $switch->watch());
        self::assertSame(4, $notifier->count());
        self::assertSame([], $logger->logs);
    }

    public function testAnAlertWithoutAdminRecipientIsMarkedWithoutALogger(): void
    {
        $switch = new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), new RecordingNotifier(), ['email']);
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame(['report'], $switch->watch());
        self::assertTrue($this->store->isLastBeatAlerted('report'));
    }

    public function testWithoutANotifierTheLateTasksAreMarkedAndReturned(): void
    {
        $switch = new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()));
        $this->heartbeats->beat('backup');
        $this->heartbeats->beat('report');

        $this->clock->modify('+2 hours');

        self::assertSame(['backup', 'report'], $switch->watch());
        self::assertTrue($this->store->isLastBeatAlerted('report'));
        self::assertSame([], $switch->watch());
    }

    public function testAnAlertThatCannotBeSentIsLoggedAndTriedAgain(): void
    {
        $exception = new RuntimeException('No transport.');
        $notifier = new class($exception) implements NotifierInterface {
            public int $calls = 0;

            public function __construct(
                private readonly RuntimeException $exception,
            ) {
            }

            public function send(Notification $notification, RecipientInterface ...$recipients): void
            {
                ++$this->calls;

                throw $this->exception;
            }
        };
        $logger = new class extends AbstractLogger {
            /**
             * @var list<array{mixed, string, array<array-key, mixed>}>
             */
            public array $logs = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->logs[] = [$level, (string) $message, $context];
            }
        };
        $this->heartbeats->beat('backup');
        $this->heartbeats->beat('report');

        $this->clock->modify('+2 hours');

        self::assertSame([], new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), $notifier, logger: $logger)->watch());
        self::assertSame(2, $notifier->calls);
        self::assertFalse($this->store->isLastBeatAlerted('backup'));
        self::assertSame([
            ['error', 'The lateness of the scheduled task {task} could not be alerted.', ['task' => 'backup', 'channel' => '*', 'exception' => $exception]],
            ['error', 'The lateness of the scheduled task {task} could not be alerted.', ['task' => 'report', 'channel' => '*', 'exception' => $exception]],
        ], $logger->logs);

        self::assertSame([], new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), $notifier)->watch());
        self::assertSame(4, $notifier->calls);
    }

    public function testARoundThatFindsTheLockTakenSkipsTheTask(): void
    {
        $locks = new LockFactory(new InMemoryStore());
        $notifier = new RecordingNotifier();
        $other = new DeadManSwitch($this->heartbeats, $this->store, $locks, $notifier);
        $during = [];
        $concurrent = new class($notifier, $other, $locks, $during) implements NotifierInterface {
            /**
             * @param list<mixed> $during
             */
            public function __construct(
                private readonly RecordingNotifier $notifier,
                private readonly DeadManSwitch $other,
                private readonly LockFactory $locks,
                public array $during,
            ) {
            }

            public function send(Notification $notification, RecipientInterface ...$recipients): void
            {
                $this->during[] = $this->other->watch();
                $this->during[] = $this->locks->createLock(DeadManSwitch::LOCK_PREFIX.'report')->acquire();
                $this->notifier->send($notification, ...$recipients);
            }
        };
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame(['report'], new DeadManSwitch($this->heartbeats, $this->store, $locks, $concurrent)->watch());
        self::assertSame([[], false], $concurrent->during);
        self::assertSame(1, $notifier->count());
        self::assertTrue($locks->createLock(DeadManSwitch::LOCK_PREFIX.'report')->acquire());
        self::assertSame([], $other->watch());
    }

    public function testTheRoundThatTakesTheLockReadsTheMarkAgain(): void
    {
        $locks = new LockFactory(new InMemoryStore());
        $notifier = new RecordingNotifier();
        $first = new DeadManSwitch($this->heartbeats, $this->store, $locks, $notifier);
        $interleaved = new class($this->store, $first) implements HeartbeatStore {
            private bool $raced = false;

            public function __construct(
                private readonly InMemoryHeartbeats $store,
                private readonly DeadManSwitch $first,
            ) {
            }

            public function lastBeat(string $task): ?DateTimeImmutable
            {
                return $this->store->lastBeat($task);
            }

            public function beat(string $task, DateTimeImmutable $at): void
            {
                $this->store->beat($task, $at);
            }

            public function isAlerted(string $task, DateTimeImmutable $beat): bool
            {
                $alerted = $this->store->isAlerted($task, $beat);

                if (!$this->raced) {
                    $this->raced = true;
                    $this->first->watch();
                }

                return $alerted;
            }

            public function markAlerted(string $task, DateTimeImmutable $beat): void
            {
                $this->store->markAlerted($task, $beat);
            }

            public function deliveries(string $task, DateTimeImmutable $beat): array
            {
                return $this->store->deliveries($task, $beat);
            }

            public function markDelivered(string $task, DateTimeImmutable $beat, string $delivery): void
            {
                $this->store->markDelivered($task, $beat, $delivery);
            }
        };
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame([], new DeadManSwitch($this->heartbeats, $interleaved, $locks, $notifier)->watch());
        self::assertSame(1, $notifier->count());
    }

    public function testTheLockIsNamedAfterTheTaskAndHeldAtMostItsDuration(): void
    {
        $store = new class implements PersistingStoreInterface {
            /**
             * @var list<array{string, string, ?float}>
             */
            public array $calls = [];

            /**
             * @var array<string, true>
             */
            private array $held = [];

            public function save(Key $key): void
            {
                $this->calls[] = ['save', (string) $key, null];
                $this->held[(string) $key] = true;
            }

            public function delete(Key $key): void
            {
                $this->calls[] = ['delete', (string) $key, null];
                unset($this->held[(string) $key]);
            }

            public function exists(Key $key): bool
            {
                return isset($this->held[(string) $key]);
            }

            public function putOffExpiration(Key $key, float $ttl): void
            {
                $this->calls[] = ['ttl', (string) $key, $ttl];
            }
        };
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame(['report'], new DeadManSwitch($this->heartbeats, $this->store, new LockFactory($store), new RecordingNotifier(), ['chat', 'push'])->watch());
        self::assertSame([
            ['save', 'phil_monitoring.heartbeat.report', null],
            ['ttl', 'phil_monitoring.heartbeat.report', 30.0],
            ['ttl', 'phil_monitoring.heartbeat.report', 30.0],
            ['ttl', 'phil_monitoring.heartbeat.report', 30.0],
            ['ttl', 'phil_monitoring.heartbeat.report', 30.0],
            ['delete', 'phil_monitoring.heartbeat.report', null],
        ], $store->calls, 'Taken, renewed before the alert, renewed after each of the two channels, released.');

        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');
        $store->calls = [];
        new DeadManSwitch($this->heartbeats, $this->store, new LockFactory($store), lockTtl: 5.0)->watch();
        self::assertSame([
            ['save', 'phil_monitoring.heartbeat.report', null],
            ['ttl', 'phil_monitoring.heartbeat.report', 5.0],
            ['ttl', 'phil_monitoring.heartbeat.report', 5.0],
            ['delete', 'phil_monitoring.heartbeat.report', null],
        ], $store->calls);
    }

    public function testARoundWhoseLockExpiredBeforeTheAlertLeavesTheTaskToTheRoundThatHoldsIt(): void
    {
        $locks = new LockFactory(new ExpiringLockStore($this->clock));
        $slow = new HookedHeartbeats($this->store, function (int $read) use ($locks): void {
            if (2 === $read) {
                $this->clock->sleep(31);
                self::assertTrue($locks->createLock(DeadManSwitch::LOCK_PREFIX.'report', 30.0, false)->acquire());
            }
        });
        $notifier = new SlowNotifier();
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame([], new DeadManSwitch(new Heartbeats([new ExpectedTask('report', 60, 30)], $slow, $this->clock), $slow, $locks, $notifier)->watch());
        self::assertSame(0, $notifier->calls);
        self::assertFalse($this->store->isLastBeatAlerted('report'));
    }

    public function testAnAlertThatOutlastedItsLockIsLoggedAndMarked(): void
    {
        $locks = new LockFactory(new ExpiringLockStore($this->clock));
        $notifier = new SlowNotifier(function () use ($locks): void {
            $this->clock->sleep(31);
            self::assertTrue($locks->createLock(DeadManSwitch::LOCK_PREFIX.'report', 30.0, false)->acquire());
        });
        $logger = new class extends AbstractLogger {
            /**
             * @var list<array{mixed, string, array<array-key, mixed>}>
             */
            public array $logs = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->logs[] = [$level, (string) $message, $context];
            }
        };
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame(['report'], new DeadManSwitch(new Heartbeats([new ExpectedTask('report', 60, 30)], $this->store, $this->clock), $this->store, $locks, $notifier, logger: $logger)->watch());
        self::assertSame(1, $notifier->calls);
        self::assertTrue($this->store->isLastBeatAlerted('report'));
        self::assertSame([['warning', 'The alert of the scheduled task {task} outlasted its lock: another round may have sent it too.', ['task' => 'report']]], $logger->logs);
    }

    public function testAnAlertWithinItsLockIsMarkedWithoutAWarning(): void
    {
        $locks = new LockFactory(new ExpiringLockStore($this->clock));
        $notifier = new SlowNotifier(function (): void {
            $this->clock->sleep(29);
        });
        $logger = new class extends AbstractLogger {
            public int $lines = 0;

            public function log($level, string|Stringable $message, array $context = []): void
            {
                ++$this->lines;
            }
        };
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame(['report'], new DeadManSwitch(new Heartbeats([new ExpectedTask('report', 60, 30)], $this->store, $this->clock), $this->store, $locks, $notifier, logger: $logger)->watch());
        self::assertSame(0, $logger->lines);
    }

    public function testALockTheStoreCannotRenewLeavesTheTaskUnalerted(): void
    {
        $store = new ExpiringLockStore($this->clock);
        $failing = new HookedHeartbeats($this->store, static function (int $read) use ($store): void {
            $store->failing = 2 === $read;
        });
        $notifier = new SlowNotifier();
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame([], new DeadManSwitch(new Heartbeats([new ExpectedTask('report', 60, 30)], $failing, $this->clock), $failing, new LockFactory($store), $notifier)->watch());
        self::assertSame(0, $notifier->calls);
        self::assertFalse($this->store->isLastBeatAlerted('report'));
    }

    public function testTheLockIsReleasedWhenTheAlertFails(): void
    {
        $locks = new LockFactory(new InMemoryStore());
        $notifier = new class implements NotifierInterface {
            public function send(Notification $notification, RecipientInterface ...$recipients): void
            {
                throw new RuntimeException('No transport.');
            }
        };
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame([], new DeadManSwitch($this->heartbeats, $this->store, $locks, $notifier)->watch());
        self::assertTrue($locks->createLock(DeadManSwitch::LOCK_PREFIX.'report')->acquire());
    }

    public function testARoundThatFindsTheLockTakenAlertsNothing(): void
    {
        $locks = new ScriptedLockStore();
        $locks->grants = false;

        $notifier = new RecordingNotifier();
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame([], new DeadManSwitch($this->heartbeats, $this->store, new LockFactory($locks), $notifier)->watch());
        self::assertSame(0, $notifier->count());
        self::assertFalse($this->store->isLastBeatAlerted('report'));
    }

    public function testAnAlertThatOutlastedItsLockIsMarkedWithoutALogger(): void
    {
        $locks = new LockFactory(new ExpiringLockStore($this->clock));
        $notifier = new SlowNotifier(function () use ($locks): void {
            $this->clock->sleep(31);
            self::assertTrue($locks->createLock(DeadManSwitch::LOCK_PREFIX.'report', 30.0, false)->acquire());
        });
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame(['report'], new DeadManSwitch(new Heartbeats([new ExpectedTask('report', 60, 30)], $this->store, $this->clock), $this->store, $locks, $notifier)->watch());
        self::assertTrue($this->store->isLastBeatAlerted('report'));
    }

    public function testALockStoreThatFailsIsLogged(): void
    {
        $failing = new class implements PersistingStoreInterface {
            public bool $saves = true;

            public function save(Key $key): void
            {
                if (!$this->saves) {
                    throw new LockStorageException('Down.');
                }
            }

            public function delete(Key $key): void
            {
                throw new LockStorageException('Down.');
            }

            public function exists(Key $key): bool
            {
                return true;
            }

            public function putOffExpiration(Key $key, float $ttl): void
            {
            }
        };
        $logger = new class extends AbstractLogger {
            /**
             * @var list<array{mixed, string, string}>
             */
            public array $logs = [];

            public function log($level, string|Stringable $message, array $context = []): void
            {
                \assert(\is_string($context['task']) && $context['exception'] instanceof Throwable);
                $this->logs[] = [$level, (string) $message, $context['task']];
            }
        };
        $notifier = new RecordingNotifier();
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        self::assertSame(['report'], new DeadManSwitch($this->heartbeats, $this->store, new LockFactory($failing), $notifier, logger: $logger)->watch());
        self::assertSame([['warning', 'The lock of the scheduled task {task} could not be released; it expires on its own.', 'report']], $logger->logs);

        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');
        $failing->saves = false;
        $logger->logs = [];

        self::assertSame([], new DeadManSwitch($this->heartbeats, $this->store, new LockFactory($failing), $notifier, logger: $logger)->watch());
        self::assertSame([['error', 'The lock of the scheduled task {task} could not be taken.', 'report']], $logger->logs);
        self::assertSame(1, $notifier->count());
        self::assertFalse($this->store->isLastBeatAlerted('report'));

        self::assertSame([], new DeadManSwitch($this->heartbeats, $this->store, new LockFactory($failing), $notifier)->watch(), 'Without a logger, the round still goes on.');
        self::assertSame(1, $notifier->count());
    }

    public function testAChannelThatFailsIsTriedAgainAloneUntilItAnswers(): void
    {
        $notifier = new FlakyNotifier([new Recipient('ops@example.com')], ['email']);
        $logger = new RecordingLogger();
        $switch = $this->late($notifier, ['chat', 'email'], $logger);

        self::assertSame(['report'], $switch->watch(), 'The chat received the alert.');
        self::assertSame([], $switch->watch());
        self::assertSame([], $switch->watch());
        self::assertSame(['chat>', 'email>ops@example.com', 'email>ops@example.com', 'email>ops@example.com'], $notifier->tries);
        self::assertFalse($this->store->isLastBeatAlerted('report'));
        self::assertCount(3, $logger->logs);
        self::assertSame('email', $logger->logs[0][2]['channel'] ?? null);
        $notifier->down = [];
        $notifier->tries = [];
        self::assertSame(['report'], $switch->watch());
        self::assertSame([], $switch->watch());
        self::assertSame(['email>ops@example.com'], $notifier->tries);
        self::assertTrue($this->store->isLastBeatAlerted('report'));
    }

    public function testAChannelThatFailsDoesNotKeepTheAlertFromTheNext(): void
    {
        $notifier = new FlakyNotifier([new Recipient('ops@example.com')], ['email']);
        $this->late($notifier, ['email', 'chat'])->watch();

        self::assertSame(['email>ops@example.com', 'chat>'], $notifier->tries);
    }

    public function testEachRecipientIsSentToOnItsOwn(): void
    {
        $notifier = new FlakyNotifier([new Recipient('a@example.com'), new Recipient('b@example.com')], ['b@example.com']);
        $switch = $this->late($notifier, ['email/ses']);
        $switch->watch();
        $switch->watch();

        self::assertSame(['email/ses>a@example.com', 'email/ses>b@example.com', 'email/ses>b@example.com'], $notifier->tries);
        self::assertSame(['email/ses#'.hash('xxh128', 'a@example.com')], $this->store->deliveries('report', $this->store->beats['report']), 'No address is written in clear.');
    }

    public function testARecipientWithoutAnAddressOnAChannelIsLeftOutOfIt(): void
    {
        $notifier = new FlakyNotifier([new Recipient('a@example.com'), new Recipient(phone: '+15550100'), new Recipient('c@example.com', '+15550101')]);
        $logger = new RecordingLogger();
        $switch = $this->late($notifier, ['email', 'sms'], $logger);

        self::assertSame(['report'], $switch->watch());
        self::assertSame(['email>a@example.com', 'email>c@example.com+15550101', 'sms>+15550100', 'sms>c@example.com+15550101'], $notifier->tries);
        self::assertSame([], $logger->logs);
    }

    public function testAChannelOfTheApplicationIsSentToEachRecipient(): void
    {
        $person = new class implements RecipientInterface {
        };
        $admins = new readonly class([3 => $person, 5 => $person]) implements AdminRecipientsProviderInterface {
            /**
             * @param array<int, RecipientInterface> $admins
             */
            public function __construct(
                private array $admins,
            ) {
            }

            public function getAdminRecipients(): array
            {
                return $this->admins;
            }
        };
        $notifier = new RecordingNotifier();
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');
        new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), $notifier, ['pager'], adminRecipients: $admins)->watch();

        self::assertSame([[$person], [$person]], array_column($notifier->sent, 1));

        $notifier = new RecordingNotifier();
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');
        new DeadManSwitch($this->heartbeats, $this->store, new LockFactory(new InMemoryStore()), $notifier, ['pager'])->watch();

        self::assertSame([[]], array_column($notifier->sent, 1), 'Without a recipient, the channel is sent to once.');
    }

    public function testWithoutAChannelThePolicyOfTheNotifierChoosesForEveryRecipient(): void
    {
        $notifier = new FlakyNotifier([new Recipient('a@example.com'), new Recipient('b@example.com')]);
        $this->late($notifier, [])->watch();

        self::assertSame(['>a@example.com,b@example.com'], $notifier->tries);
        self::assertSame(['*'], $this->store->deliveries('report', $this->store->beats['report']));
    }

    public function testAChatReceivesOneMessageWhateverTheNumberOfRecipientsOfTheNotifier(): void
    {
        $chat = new RecordingChannel();
        $notifier = new Notifier(['chat' => $chat]);
        $notifier->addAdminRecipient(new Recipient('a@example.com'));
        $notifier->addAdminRecipient(new Recipient('b@example.com'));
        $this->late($notifier, ['chat'])->watch();

        self::assertSame(1, $chat->notified);
    }

    public function testAnEmailWithoutRecipientThatTheNotifierRefusesIsLoggedOnce(): void
    {
        $logger = new RecordingLogger();
        $switch = $this->late(new Notifier(['email' => new RecordingChannel(false)]), ['email'], $logger);

        self::assertSame(['report'], $switch->watch());
        self::assertSame([], $switch->watch());
        self::assertSame(['warning'], array_column($logger->logs, 0));
        self::assertInstanceOf(LogicException::class, $logger->logs[0][2]['exception'] ?? null);
    }

    public function testATaskThatBeatsDuringItsAlertIsAlertedAtItsNextLateness(): void
    {
        $notifier = new SlowNotifier(function (): void {
            $this->heartbeats->beat('report');
        });
        $switch = $this->late($notifier, ['chat']);

        self::assertSame(['report'], $switch->watch());
        self::assertSame([], $switch->watch());
        $this->clock->modify('+2 minutes');
        self::assertSame(['report'], $switch->watch());
        self::assertSame(2, $notifier->calls);
    }

    public function testASendThatOutlastsTheLockLeavesTheRestToTheRoundThatHoldsIt(): void
    {
        $locks = new LockFactory(new ExpiringLockStore($this->clock));
        $notifier = new FlakyNotifier(during: function () use ($locks): void {
            $this->clock->sleep(31);
            self::assertTrue($locks->createLock(DeadManSwitch::LOCK_PREFIX.'report', 30.0, false)->acquire());
        });

        self::assertSame(['report'], $this->late($notifier, ['chat', 'push'], locks: $locks)->watch());
        self::assertSame(['chat>'], $notifier->tries);
        self::assertSame(['chat'], $this->store->deliveries('report', $this->store->beats['report']));
        self::assertFalse($this->store->isLastBeatAlerted('report'));
    }

    public function testASendThatOutlastsTheLockStillLetsTheNextChannelBeAlertedWhenNoRoundTookIt(): void
    {
        $notifier = new FlakyNotifier(down: ['chat'], during: function (string $try): void {
            if ('chat>' === $try) {
                $this->clock->sleep(60);
            }
        });
        $logger = new RecordingLogger();

        self::assertSame(['report'], $this->late($notifier, ['chat', 'push'], $logger, new LockFactory(new ExpiringLockStore($this->clock)))->watch());
        self::assertSame(['chat>', 'push>'], $notifier->tries);
        self::assertSame(['error', 'warning'], array_column($logger->logs, 0));
    }

    public function testWhatAnotherRoundSentWhileTheLockWasLostIsNotSentAgain(): void
    {
        $notifier = new FlakyNotifier(during: function (): void {
            $this->clock->sleep(31);
            $this->store->markDelivered('report', $this->store->beats['report'], 'push');
        });

        self::assertSame(['report'], $this->late($notifier, ['chat', 'push'], locks: new LockFactory(new ExpiringLockStore($this->clock)))->watch());
        self::assertSame(['chat>'], $notifier->tries);
        self::assertTrue($this->store->isLastBeatAlerted('report'));
    }

    public function testALockStoreThatFailsDuringTheAlertStopsTheRound(): void
    {
        $store = new ExpiringLockStore($this->clock);
        $notifier = new FlakyNotifier(during: static function () use ($store): void {
            $store->failing = true;
        });

        self::assertSame(['report'], $this->late($notifier, ['chat', 'push'], locks: new LockFactory($store))->watch());
        self::assertSame(['chat>'], $notifier->tries);
    }

    public function testTheCheckIsDegradedWhileATaskIsLate(): void
    {
        $check = new HeartbeatsCheck($this->heartbeats);

        self::assertSame('heartbeats', $check->name());
        self::assertSame(HealthStatus::Up, $check->check()->status);
        self::assertSame('2 tasks, none late.', $check->check()->summary);

        $this->heartbeats->beat('backup');
        $this->heartbeats->beat('report');

        $this->clock->modify('+2 hours');

        self::assertSame(HealthStatus::Degraded, $check->check()->status);
        self::assertSame('Late: backup, report.', $check->check()->summary);
    }

    public function testTheCheckIsDegradedWhileABeatIsAheadOfTheClock(): void
    {
        $check = new HeartbeatsCheck($this->heartbeats);
        $this->store->beat('backup', new DateTimeImmutable('2026-11-09 10:00:00 UTC'));

        self::assertSame(HealthStatus::Degraded, $check->check()->status);
        self::assertSame('Ahead of the clock: backup.', $check->check()->summary);

        $this->store->beat('report', new DateTimeImmutable('2026-11-08 09:00:00 UTC'));
        self::assertSame('Late: report. Ahead of the clock: backup.', $check->check()->summary);
    }

    /**
     * A switch whose task "report" is late.
     *
     * @param list<string> $channels
     */
    private function late(NotifierInterface $notifier, array $channels, ?LoggerInterface $logger = null, ?LockFactory $locks = null): DeadManSwitch
    {
        $this->heartbeats->beat('report');
        $this->clock->modify('+2 minutes');

        return new DeadManSwitch($this->heartbeats, $this->store, $locks ?? new LockFactory(new InMemoryStore()), $notifier, $channels, logger: $logger);
    }
}
