<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application;

use Closure;
use DateInterval;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

/**
 * Deletes what the newsletter has kept long enough: the subscriptions nobody confirmed.
 */
final readonly class Retention
{
    /** What one query deletes at most, so that none holds the tables for long. */
    public const int BATCH = 1000;

    /**
     * @param string|null $unconfirmed how long a subscription waits for its confirmation, such as "30 days"; `null` for ever
     */
    public function __construct(
        private Subscriptions $subscriptions,
        private ClockInterface $clock,
        private ?string $unconfirmed = '30 days',
    ) {
    }

    /**
     * @param int $limit how many of each kind are deleted at most, one at least
     *
     * @return array{subscriptions: int} how many were deleted
     */
    public function purge(int $limit): array
    {
        return [
            'subscriptions' => $this->batches($this->unconfirmed, $limit, $this->subscriptions->expireUnconfirmed(...)),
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
            $batch = min(self::BATCH, max(1, $limit) - $deleted);
            $done = $delete($before, $batch);
            $deleted += $done;
        } while ($done >= $batch && $deleted < $limit);

        return $deleted;
    }
}
