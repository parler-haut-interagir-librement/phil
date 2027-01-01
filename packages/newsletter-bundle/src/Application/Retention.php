<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Phil\NewsletterBundle\Domain\Contract\DeliveryRepository;
use Phil\NewsletterBundle\Domain\Contract\EngagementRepository;
use Psr\Clock\ClockInterface;

/**
 * Deletes what the newsletter has kept long enough: the subscriptions nobody confirmed, those left since, the
 * messages sent to each person and their clicks. What names nobody stays: the totals of the links, the reasons to leave, the counts of the send runs.
 */
final readonly class Retention
{
    /** What one query deletes at most, so that none holds the tables for long. */
    public const int BATCH = 1000;

    /**
     * @param string|null $unconfirmed how long a subscription waits for its confirmation, such as "30 days"; `null` for ever
     * @param string|null $recipients  how long what names a recipient is kept, such as "13 months"; `null` for ever
     * @param string|null $ended       how long a subscription is kept once it is left, such as "30 days"; `null` for ever
     */
    public function __construct(
        private Subscriptions $subscriptions,
        private DeliveryRepository $deliveries,
        private EngagementRepository $engagement,
        private ClockInterface $clock,
        private ?string $unconfirmed = '30 days',
        private ?string $recipients = '13 months',
        private ?string $ended = null,
    ) {
    }

    /**
     * @param int $limit how many of each kind are deleted at most, one at least
     *
     * @return array{subscriptions: int, ended: int, messages: int, clicks: int} how many were deleted
     */
    public function purge(int $limit): array
    {
        return [
            'subscriptions' => $this->batches($this->unconfirmed, $limit, $this->subscriptions->expireUnconfirmed(...)),
            'ended' => $this->batches($this->ended, $limit, $this->subscriptions->deleteEnded(...)),
            'messages' => $this->batches($this->recipients, $limit, $this->deliveries->purge(...)),
            'clicks' => $this->batches($this->recipients, $limit, $this->engagement->purgeRecipientClicks(...)),
        ];
    }

    /**
     * @param Closure(DateTimeImmutable, int): int $delete
     */
    private function batches(?string $duration, int $limit, Closure $delete): int
    {
        if (null === $duration) {
            return 0;
        }

        $before = $this->clock->now()->sub(DateInterval::createFromDateString($duration));
        $deleted = 0;

        do {
            $batch = min(self::BATCH, $limit - $deleted);
            $done = $delete($before, $batch);
            $deleted += $done;
        } while ($done >= $batch && $deleted < $limit);

        return $deleted;
    }
}
