<?php

declare(strict_types=1);

namespace Phil\EmailAddressBundle\Infrastructure\Cache;

use Closure;
use DateTimeImmutable;
use Override;
use Phil\EmailAddressBundle\Domain\Contract\BounceHistoryRepository;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Component\Lock\LockFactory;

/**
 * The bounce history in a cache pool of the application: a claim is an item that expires with it, the soft bounces of
 * a subject one item that holds their times, each under its notice. Every key is a hash: no address reaches the pool.
 *
 * The pool must keep its items until they expire — a filesystem, Redis or database pool, not `cache.adapter.array` —
 * and be shared by the web servers and the workers that receive bounces. PSR-6 has no write that fails when the item is
 * there: a lock factory whose store they share too makes each read and its write one operation. Without one, two workers
 * that receive bounces at the same instant may decide a notice twice, or lose a soft bounce.
 */
final readonly class CacheBounceHistoryRepository implements BounceHistoryRepository
{
    /** Four days: a window in months lasts up to three days more from one month to the next. */
    private const int MARGIN = 345_600;

    public function __construct(
        private CacheItemPoolInterface $pool,
        private ?LockFactory $locks = null,
    ) {
    }

    #[Override]
    public function claim(string $key, DateTimeImmutable $until): bool
    {
        $claimKey = $this->claimKey($key);

        return $this->locked($claimKey, function () use ($claimKey, $until): bool {
            $item = $this->pool->getItem($claimKey);

            if ($item->isHit()) {
                return false;
            }

            $this->pool->save($item->set($until->getTimestamp())->expiresAt($until));

            return true;
        });
    }

    #[Override]
    public function release(string $key): void
    {
        $claimKey = $this->claimKey($key);
        $this->locked($claimKey, fn (): bool => $this->pool->deleteItem($claimKey));
    }

    #[Override]
    public function recordSoftBounce(string $subject, string $key, DateTimeImmutable $at, DateTimeImmutable $since): int
    {
        $softKey = $this->softKey($subject);

        return $this->locked($softKey, function () use ($softKey, $key, $at, $since): int {
            $item = $this->pool->getItem($softKey);
            $stored = $item->isHit() ? $item->get() : [];
            $start = $since->getTimestamp();
            // The versions before 0.2 kept a list of times: they count until they leave the window.
            $times = array_filter(\is_array($stored) ? $stored : [], static fn (mixed $time): bool => \is_int($time) && $time >= $start);
            $times[hash('xxh128', $key)] = $at->getTimestamp();
            // The filter above decides the window: the item outlives it.
            $end = 2 * $at->getTimestamp() - $start + self::MARGIN;
            $this->pool->save($item->set($times)->expiresAt(new DateTimeImmutable('@'.$end)));

            return \count($times);
        });
    }

    #[Override]
    public function forgetSoftBounces(string $subject): void
    {
        $softKey = $this->softKey($subject);
        $this->locked($softKey, fn (): bool => $this->pool->deleteItem($softKey));
    }

    /**
     * @template T of bool|int
     *
     * @param Closure(): T $operation
     *
     * @return T
     */
    private function locked(string $cacheKey, Closure $operation): bool|int
    {
        $lock = $this->locks?->createLock($cacheKey, 10.0);
        $lock?->acquire(true);

        try {
            return $operation();
        } finally {
            $lock?->release();
        }
    }

    private function claimKey(string $key): string
    {
        return 'phil_email_address.claim.'.hash('xxh128', $key);
    }

    private function softKey(string $subject): string
    {
        return 'phil_email_address.soft.'.hash('xxh128', $subject);
    }
}
