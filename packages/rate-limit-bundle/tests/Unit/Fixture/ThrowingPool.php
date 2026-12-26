<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Tests\Unit\Fixture;

use Override;
use Psr\Cache\CacheItemInterface;
use RuntimeException;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\ProxyAdapter;
use Symfony\Component\Cache\CacheItem;

/**
 * A pool of another library with its server down: it throws, on the read or only on the write.
 */
final class ThrowingPool extends ProxyAdapter
{
    public function __construct(
        private readonly bool $reads,
    ) {
        parent::__construct(new ArrayAdapter());
    }

    #[Override]
    public function getItem(mixed $key): CacheItem
    {
        return $this->reads ? parent::getItem($key) : throw new RuntimeException('The cache server cannot be read.');
    }

    #[Override]
    public function save(CacheItemInterface $item): bool
    {
        throw new RuntimeException('The cache server cannot be written.');
    }
}
