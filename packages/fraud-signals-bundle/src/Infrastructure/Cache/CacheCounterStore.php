<?php

declare(strict_types=1);

namespace Phil\FraudSignalsBundle\Infrastructure\Cache;

use Override;
use Phil\FraudSignals\Contract\CounterStoreInterface;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * The velocity counters in a cache pool every worker shares, Redis or Valkey in production. Each key holds its count
 * and the end of its window, and expires with the window.
 *
 * A cache pool has no atomic increment: with a lock factory, a key is counted under its lock; without one, two workers
 * that count one key at once may count it once, which only ever undercounts.
 */
final readonly class CacheCounterStore implements CounterStoreInterface
{
    private const string KEY_PREFIX = 'phil_fraud_signals.';

    private const float LOCK_TTL = 10.0;

    public function __construct(
        private CacheItemPoolInterface $pool,
        private ClockInterface $clock,
        private ?LockFactory $locks = null,
    ) {
    }

    #[Override]
    public function hit(string $key, int $windowSeconds): int
    {
        // Hashed: a custom signal's key may hold the characters PSR-6 reserves, such as `:` and `@`.
        $cacheKey = self::KEY_PREFIX.hash('sha256', $key);
        $lock = $this->locks?->createLock($cacheKey, self::LOCK_TTL);
        $lock?->acquire(true);

        try {
            $item = $this->pool->getItem($cacheKey);
            $now = $this->clock->now()->getTimestamp();
            [$count, $end] = $this->window($item->isHit() ? $item->get() : null, $now) ?? [0, $now + $windowSeconds];
            $this->pool->save($item->set([++$count, $end])->expiresAfter($end - $now));

            return $count;
        } finally {
            $lock?->release();
        }
    }

    /**
     * The count and the end of the window a cache item holds, or null when it holds none still open.
     *
     * @return array{int, int}|null
     */
    private function window(mixed $value, int $now): ?array
    {
        if (!\is_array($value) || !isset($value[0], $value[1]) || !\is_int($value[0]) || !\is_int($value[1]) || $value[1] <= $now) {
            return null;
        }

        return [$value[0], $value[1]];
    }
}
