<?php

declare(strict_types=1);

namespace Phil\RateLimit;

use Override;
use Phil\RateLimit\Exception\StoreUnavailable;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\RateLimiter\LimiterStateInterface;
use Symfony\Component\RateLimiter\Storage\StorageInterface;

/**
 * A storage of `symfony/rate-limiter` over a PSR-6 pool that throws when the pool did not keep a count.
 *
 * The pools of `symfony/cache` catch the errors of their adapter and answer `false`, which the `CacheStorage` of
 * Symfony ignores: with its server down, every request then starts a fresh count and passes. A limiter saves each hit
 * it accepts, so the write alone tells the failure, even when the read that came first passed for a new key.
 */
final readonly class StrictCacheStorage implements StorageInterface
{
    public function __construct(
        private CacheItemPoolInterface $pool,
    ) {
    }

    /**
     * @throws StoreUnavailable when the pool did not save the count
     */
    #[Override]
    public function save(LimiterStateInterface $limiterState): void
    {
        $item = $this->pool->getItem($this->keyOf($limiterState->getId()))->set($limiterState);
        $seconds = $limiterState->getExpirationTime();

        if (null !== $seconds) {
            $item->expiresAfter($seconds);
        }

        if (!$this->pool->save($item)) {
            throw StoreUnavailable::notSaved();
        }
    }

    #[Override]
    public function fetch(string $limiterStateId): ?LimiterStateInterface
    {
        $state = $this->pool->getItem($this->keyOf($limiterStateId))->get();

        return $state instanceof LimiterStateInterface ? $state : null;
    }

    /**
     * @throws StoreUnavailable when the pool did not delete the count
     */
    #[Override]
    public function delete(string $limiterStateId): void
    {
        if (!$this->pool->deleteItem($this->keyOf($limiterStateId))) {
            throw StoreUnavailable::notDeleted();
        }
    }

    private function keyOf(string $limiterStateId): string
    {
        return hash('sha256', $limiterStateId);
    }
}
