<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Fixture;

use Override;
use Psr\Cache\CacheItemInterface;
use Symfony\Component\Cache\Adapter\ProxyAdapter;

/**
 * A pool that behaves as those of `symfony/cache` with their server down: it reads nothing back, keeps nothing, and
 * says so by its answer alone.
 */
final class UnsavingPool extends ProxyAdapter
{
    #[Override]
    public function save(CacheItemInterface $item): bool
    {
        return false;
    }

    #[Override]
    public function deleteItem(mixed $key): bool
    {
        return false;
    }
}
