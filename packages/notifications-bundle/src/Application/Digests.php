<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application;

use DateTimeImmutable;
use Phil\NotificationsBundle\Application\Contract\DigestRuns;
use Phil\NotificationsBundle\Application\Contract\DigestSender;
use Phil\NotificationsBundle\Application\Contract\NotificationPreferences;
use Phil\NotificationsBundle\Application\Contract\RecipientDirectory;
use Phil\NotificationsBundle\Application\Message\SendDigest;
use Phil\NotificationsBundle\Application\Preferences\DigestFrequency;
use Phil\NotificationsBundle\Application\Preferences\RecipientSettings;
use Phil\NotificationsBundle\Domain\Contract\NotificationRepository;
use Phil\NotificationsBundle\Domain\Model\Notification;
use Psr\Clock\ClockInterface;
use Symfony\Component\Messenger\BatchDispatcher;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Notifier\Recipient\RecipientInterface;
use Throwable;

/**
 * The email digests: a sweep finds, a page at a time, the recipients with unread notifications no digest held, changed
 * within the frequency's window — or since the last sweep, when the application missed some —, and sends each who chose
 * that frequency their digest — through one message each when a bus carries them, the messages of a page sent to the
 * transport in one batch through Messenger's `BatchDispatcher`. A digest holds the oldest unread notifications first, up
 * to the limit, and says how many more wait in the centre: the next one holds those still in its window, and a
 * notification collapsed into after it was sent comes back.
 *
 * It leaves out the notifications the recipient gets no email for — their type sends none, or they turned it off —, and
 * those of a type with `digest: false`, which are emailed at once.
 *
 * The notifications are marked before the email goes, and given back when it fails or cannot leave, as for a
 * recipient without an email address: of two digests built at once — two
 * workers, a `SendDigest` delivered again —, each notification goes in the one whose mark lands, never in both.
 *
 * The messages carry how far back they look: one tried again hours later still holds the notifications its first try
 * would have, which a window counted from the retry would lose.
 */
final readonly class Digests
{
    public const int PAGE = 200;

    /**
     * @param positive-int $limit how many notifications a digest holds at most
     */
    public function __construct(
        private NotificationRepository $repository,
        private NotificationPreferences $preferences,
        private NotificationTypes $types,
        private RecipientDirectory $directory,
        private NotificationRenderer $renderer,
        private DigestSender $sender,
        private ClockInterface $clock,
        private int $limit,
        private ?MessageBusInterface $bus = null,
        private ?DigestRuns $runs = null,
    ) {
    }

    /**
     * @param ?DateTimeImmutable $since how far back to look, further when the last sweep is older; the window of the
     *                                  frequency before now when null
     *
     * @return int how many recipients a digest was sent to, or dispatched for
     */
    public function sweep(DigestFrequency $frequency, ?DateTimeImmutable $since = null): int
    {
        $since = $this->since($frequency, $since);

        if (!$since instanceof DateTimeImmutable) {
            return 0;
        }

        $startedAt = $this->clock->now();
        $since = min($since, $this->runs?->coveredUntil($frequency) ?? $since);
        $sent = 0;
        $after = null;

        $batches = $this->bus instanceof MessageBusInterface ? new BatchDispatcher($this->bus) : null;

        do {
            $recipients = $this->repository->awaitingDigest($since, $after, self::PAGE);
            $messages = [];

            foreach ($recipients as $recipient) {
                $after = $recipient;

                if ($frequency !== $this->preferences->settingsFor($recipient)->digest) {
                    continue;
                }

                if ($batches instanceof BatchDispatcher) {
                    $messages[] = new SendDigest($recipient, $frequency, $since);
                    ++$sent;
                } elseif ($this->send($recipient, $frequency, $since)) {
                    ++$sent;
                }
            }

            $batches?->dispatch($messages);
        } while (self::PAGE === \count($recipients));

        $this->runs?->record($frequency, $startedAt);

        return $sent;
    }

    /**
     * @param ?DateTimeImmutable $since how far back to look; the window of the frequency before now when null
     *
     * @return bool whether a digest was sent
     */
    public function send(string $recipient, DigestFrequency $frequency, ?DateTimeImmutable $since = null): bool
    {
        $since = $this->since($frequency, $since);
        $settings = $this->preferences->settingsFor($recipient);

        if (!$since instanceof DateTimeImmutable || $frequency !== $settings->digest) {
            return false;
        }

        $contact = $this->directory->contact($recipient);
        $types = $this->held($settings);
        $notifications = $this->repository->undigested($recipient, $since, $this->limit, $types);

        if (!$contact instanceof RecipientInterface || [] === $notifications) {
            return false;
        }

        $full = \count($notifications) === $this->limit;
        $marked = $this->repository->markDigested($recipient, $notifications, $this->clock->now());
        $notifications = array_values(array_filter($notifications, static fn (Notification $n): bool => \in_array($n->id, $marked, true)));

        if ([] === $notifications) {
            return false;
        }

        try {
            $left = $full ? $this->repository->undigestedCount($recipient, $since, $types) : 0;
            $sent = $this->sender->send($contact, $frequency, array_map(fn (Notification $n): RenderedNotification => $this->renderer->render($n, $settings->locale), $notifications), $settings->locale, $left);
        } catch (Throwable $throwable) {
            $this->repository->unmarkDigested($recipient, $marked);

            throw $throwable;
        }

        if (!$sent) {
            $this->repository->unmarkDigested($recipient, $marked);
        }

        return $sent;
    }

    /**
     * @return list<string> the types whose emails the digest replaces for the recipient
     */
    private function held(RecipientSettings $settings): array
    {
        $keys = [];

        foreach ($this->types->all() as $type) {
            if ($type->digest && \in_array(Channels::EMAIL, $type->channels, true) && $settings->allows($type->key, Channels::EMAIL)) {
                $keys[] = $type->key;
            }
        }

        return $keys;
    }

    private function since(DigestFrequency $frequency, ?DateTimeImmutable $given): ?DateTimeImmutable
    {
        return DigestFrequency::Never === $frequency ? null : $given ?? $frequency->since($this->clock->now());
    }
}
