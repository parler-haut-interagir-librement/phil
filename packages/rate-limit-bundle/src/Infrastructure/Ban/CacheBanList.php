<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Infrastructure\Ban;

use Override;
use Phil\RateLimitBundle\Application\Contract\BanList;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use RuntimeException;
use Symfony\Component\Clock\Clock;

/**
 * The bans in a PSR-6 pool: each key's end as a timestamp, under the SHA-256 of the key, which PSR-6 accepts whatever
 * the key holds, and expiring with the ban.
 */
final readonly class CacheBanList implements BanList
{
    public const string PREFIX = 'phil_rate_limit.ban.';

    public function __construct(
        private CacheItemPoolInterface $pool,
        private ?ClockInterface $clock = null,
    ) {
    }

    #[Override]
    public function secondsLeft(string $key): int
    {
        $until = $this->pool->getItem($this->itemKeyOf($key))->get();

        return \is_int($until) ? max(0, $until - $this->now()) : 0;
    }

    #[Override]
    public function ban(string $key, int $seconds): void
    {
        $item = $this->pool->getItem($this->itemKeyOf($key));

        if (!$this->pool->save($item->set($this->now() + $seconds)->expiresAfter($seconds))) {
            throw new RuntimeException('The cache pool did not save a ban.');
        }
    }

    private function itemKeyOf(string $key): string
    {
        return self::PREFIX.hash('sha256', $key);
    }

    private function now(): int
    {
        return ($this->clock ?? Clock::get())->now()->getTimestamp();
    }
}
