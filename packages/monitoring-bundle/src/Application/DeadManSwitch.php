<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use Phil\MonitoringBundle\Domain\Contract\HeartbeatStore;
use Psr\Log\LoggerInterface;
use Symfony\Component\Lock\Exception\LockAcquiringException;
use Symfony\Component\Lock\Exception\LockReleasingException;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\LockInterface;
use Symfony\Component\Notifier\AdminRecipientsProviderInterface;
use Symfony\Component\Notifier\Notification\Notification;
use Symfony\Component\Notifier\NotifierInterface;
use Symfony\Component\Notifier\Recipient\EmailRecipientInterface;
use Symfony\Component\Notifier\Recipient\RecipientInterface;
use Symfony\Component\Notifier\Recipient\SmsRecipientInterface;
use Throwable;

/**
 * Alerts once per lateness: a task late and not yet alerted is notified, then marked, and stays quiet until its next
 * lateness. The notification names the task and its moments only. Without a notifier, the late tasks are marked and
 * returned, for the caller to report.
 *
 * The notifier stops at the first channel that fails: each channel is therefore sent to on its own, and "email" and
 * "sms" once per admin recipient. What was sent is kept with the beat; what failed is logged, the others are still sent
 * to, and the next round tries it again alone. The task is marked once nothing is left to send. Without channels, the
 * policy of the notifier chooses them, and the alert is a single send.
 *
 * The admin recipients are those of `$adminRecipients`, or of the notifier when it provides them itself. A recipient
 * without an email address is left out of "email", one without a phone number out of "sms". When none is left, the alert
 * reaches no one there: it is logged as a warning, and not tried again.
 *
 * Each task is alerted under a lock named after it, taken without waiting and held at most `$lockTtl` seconds: two
 * workers, or two servers sharing the lock store, never alert the same lateness twice. The round that finds the lock
 * taken skips the task; the one that holds it reads the alert mark again, then renews the lock before the first send
 * and after each: `$lockTtl` must exceed the longest send of the notifier, its transport's timeout when it sends at
 * once, not their sum. A send that outlasted the lock is logged as one that may have been sent twice; the round goes
 * on only when it can take the lock again, without sending what another sent meanwhile. A lock store that fails is
 * logged: the task waits for the next round, and a lock that cannot be released expires on its own.
 */
final readonly class DeadManSwitch
{
    /**
     * The prefix of the name of the lock of a task.
     */
    public const string LOCK_PREFIX = 'phil_monitoring.heartbeat.';

    /**
     * The channels of Notifier that read no recipient: one message, whatever the number of admin recipients.
     */
    private const array SHARED_CHANNELS = ['chat', 'push', 'desktop', 'browser'];

    /**
     * @param list<string>                      $channels        the Notifier channels of the alert: "chat", "email", "chat/slack"…
     * @param float                             $lockTtl         the seconds a round holds the lock of a task at most
     * @param ?AdminRecipientsProviderInterface $adminRecipients the provider of the recipients of the alert; the notifier when null and it provides them
     */
    public function __construct(
        private Heartbeats $heartbeats,
        private HeartbeatStore $store,
        private LockFactory $locks,
        private ?NotifierInterface $notifier = null,
        private array $channels = [],
        private string $importance = Notification::IMPORTANCE_URGENT,
        private ?LoggerInterface $logger = null,
        private float $lockTtl = 30.0,
        private ?AdminRecipientsProviderInterface $adminRecipients = null,
    ) {
    }

    /**
     * Alerts the tasks late since their last alert.
     *
     * @return list<string> the names of the tasks of which this round sent an alert, on one channel at least
     */
    public function watch(): array
    {
        $alerted = [];

        foreach ($this->heartbeats->statuses() as $status) {
            $lateSince = $status->lateSince();

            if (!$status->lastBeatAt instanceof DateTimeImmutable || !$lateSince instanceof DateTimeImmutable || $this->store->isAlerted($status->task, $status->lastBeatAt)) {
                continue;
            }

            if ($this->alert($status->task, $status->lastBeatAt, $lateSince)) {
                $alerted[] = $status->task;
            }
        }

        return $alerted;
    }

    /**
     * Alerts a late task under its lock: false when another round holds the lock, has alerted it already, or nothing
     * could be sent.
     */
    private function alert(string $task, DateTimeImmutable $beat, DateTimeImmutable $lateSince): bool
    {
        $lock = $this->locks->createLock(self::LOCK_PREFIX.$task, $this->lockTtl, false);

        try {
            if (!$lock->acquire()) {
                return false;
            }
        } catch (LockAcquiringException $lockAcquiringException) {
            $this->logger?->error('The lock of the scheduled task {task} could not be taken.', ['task' => $task, 'exception' => $lockAcquiringException]);

            return false;
        }

        try {
            if ($this->store->isAlerted($task, $beat) || !$this->stillHeld($lock)) {
                return false;
            }

            return $this->send($lock, $task, $beat, $lateSince);
        } finally {
            try {
                $lock->release();
            } catch (LockReleasingException $exception) {
                $this->logger?->warning('The lock of the scheduled task {task} could not be released; it expires on its own.', ['task' => $task, 'exception' => $exception]);
            }
        }
    }

    /**
     * Sends what was not sent yet, and marks the task once nothing is left: true when something was sent, or the alert
     * is complete.
     */
    private function send(LockInterface $lock, string $task, DateTimeImmutable $beat, DateTimeImmutable $lateSince): bool
    {
        if (!$this->notifier instanceof NotifierInterface) {
            $this->store->markAlerted($task, $beat);

            return true;
        }

        $held = true;
        $complete = true;
        $sent = false;

        foreach ($this->pending() as $delivery => [$channels, $recipients]) {
            if (!$held && !$this->taken($lock)) {
                return $sent;
            }

            if (\in_array($delivery, $this->store->deliveries($task, $beat), true)) {
                continue;
            }

            if ($this->deliver($this->notifier, $task, $lateSince, $channels, $recipients)) {
                $this->store->markDelivered($task, $beat, $delivery);
                $sent = true;
            } else {
                $complete = false;
            }

            $held = $this->stillHeld($lock);

            if (!$held) {
                $this->logger?->warning('The alert of the scheduled task {task} outlasted its lock: another round may have sent it too.', ['task' => $task]);
            }
        }

        if ($complete) {
            $this->store->markAlerted($task, $beat);
        }

        return $sent || $complete;
    }

    /**
     * Whether the lock is still this round's once renewed for another `$lockTtl` seconds.
     */
    private function stillHeld(LockInterface $lock): bool
    {
        try {
            $lock->refresh();

            return $lock->isAcquired();
        } catch (Exception) {
            return false;
        }
    }

    /**
     * Whether a lock this round lost could be taken again: no other round holds it.
     */
    private function taken(LockInterface $lock): bool
    {
        try {
            return $lock->acquire();
        } catch (LockAcquiringException) {
            return false;
        }
    }

    /**
     * The sends of an alert, by the key that says each was done. The key holds the hash of an address, which keeps the
     * address out of the store in clear, but does not make it anonymous.
     *
     * @return array<string, array{list<string>, list<RecipientInterface>}> the channels and the recipients of each
     */
    private function pending(): array
    {
        $admins = array_values($this->adminRecipients()?->getAdminRecipients() ?? []);

        if ([] === $this->channels) {
            return ['*' => [[], $admins]];
        }

        $pending = [];

        foreach ($this->channels as $channel) {
            $addresses = $this->addresses($channel, $admins);

            foreach ($addresses as $position => $address) {
                $pending[$channel.'#'.hash('xxh128', $address)] = [[$channel], [$admins[$position]]];
            }

            if ([] === $addresses) {
                $pending[$channel] = [[$channel], []];
            }
        }

        return $pending;
    }

    /**
     * The address of each recipient the channel sends to on its own, by its position; its position for a channel of the
     * application, whose recipients are unknown here.
     *
     * @param list<RecipientInterface> $admins
     *
     * @return array<int, string>
     */
    private function addresses(string $channel, array $admins): array
    {
        $kind = $this->kind($channel);

        if (\in_array($kind, self::SHARED_CHANNELS, true)) {
            return [];
        }

        return array_filter(array_map(static fn (RecipientInterface $admin, int $position): string => match ($kind) {
            'email' => $admin instanceof EmailRecipientInterface ? $admin->getEmail() : '',
            'sms' => $admin instanceof SmsRecipientInterface ? $admin->getPhone() : '',
            default => (string) $position,
        }, $admins, array_keys($admins)), static fn (string $address): bool => '' !== $address);
    }

    /**
     * Sends one part of the alert: false when it is to be tried again.
     *
     * @param list<string>             $channels
     * @param list<RecipientInterface> $recipients
     */
    private function deliver(NotifierInterface $notifier, string $task, DateTimeImmutable $lateSince, array $channels, array $recipients): bool
    {
        $notification = new Notification(\sprintf('Scheduled task "%s" is late', $task), $channels)
            ->content(\sprintf('It was expected to run again by %s.', $lateSince->format(DateTimeInterface::ATOM)))
            ->importance($this->importance);
        $context = ['task' => $task, 'channel' => $channels[0] ?? '*'];
        $unreached = [] === $recipients && \in_array($this->kind($context['channel']), ['email', 'sms'], true);

        try {
            $notifier->send($notification, ...$recipients);
        } catch (Throwable $throwable) {
            $context['exception'] = $throwable;

            if (!$unreached) {
                $this->logger?->error('The lateness of the scheduled task {task} could not be alerted.', $context);

                return false;
            }
        }

        if ($unreached) {
            $this->logger?->warning('The alert of the scheduled task {task} has no admin recipient: its email or sms channel reached no one.', $context);
        }

        return true;
    }

    /**
     * The channel without its transport: "chat" for "chat/slack".
     */
    private function kind(string $channel): string
    {
        return explode('/', $channel)[0];
    }

    private function adminRecipients(): ?AdminRecipientsProviderInterface
    {
        if ($this->adminRecipients instanceof AdminRecipientsProviderInterface) {
            return $this->adminRecipients;
        }

        return $this->notifier instanceof AdminRecipientsProviderInterface ? $this->notifier : null;
    }
}
