<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Infrastructure\Abuse;

use Override;
use Phil\RateLimitBundle\Application\Contract\AbuseMemory;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\Clock;

/**
 * The reports logged lately in a PSR-6 pool: the end of each fingerprint's window as a timestamp, under its SHA-256,
 * which PSR-6 accepts whatever the fingerprint holds, and expiring with the window. The end is compared with the clock
 * rather than left to the pool's expiry alone, so that a pool that keeps an item a little longer never hides a report.
 */
final readonly class CacheAbuseMemory implements AbuseMemory
{
    public const string PREFIX = 'phil_rate_limit.abuse.';

    public function __construct(
        private CacheItemPoolInterface $pool,
        private ?ClockInterface $clock = null,
    ) {
    }

    #[Override]
    public function isNew(string $fingerprint, int $seconds): bool
    {
        $item = $this->pool->getItem(self::PREFIX.hash('sha256', $fingerprint));
        $until = $item->get();
        $now = ($this->clock ?? Clock::get())->now()->getTimestamp();

        if (\is_int($until) && $until > $now) {
            return false;
        }

        $this->pool->save($item->set($now + $seconds)->expiresAfter($seconds));

        return true;
    }
}
