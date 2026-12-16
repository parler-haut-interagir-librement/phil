<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Support;

use Override;
use Psr\Cache\CacheItemInterface;
use Psr\Cache\CacheItemPoolInterface;

/**
 * A pool that reads and writes but fails every delete, as a cache that went read-only.
 */
final class UndeletablePool implements CacheItemPoolInterface
{
    public int $deletes = 0;

    public function __construct(
        private readonly CacheItemPoolInterface $pool,
    ) {
    }

    #[Override]
    public function getItem(string $key): CacheItemInterface
    {
        return $this->pool->getItem($key);
    }

    /**
     * @param array<string> $keys
     *
     * @return iterable<string, CacheItemInterface>
     */
    #[Override]
    public function getItems(array $keys = []): iterable
    {
        $items = [];

        foreach ($keys as $key) {
            $items[$key] = $this->pool->getItem($key);
        }

        return $items;
    }

    #[Override]
    public function hasItem(string $key): bool
    {
        return $this->pool->hasItem($key);
    }

    #[Override]
    public function clear(): bool
    {
        return false;
    }

    #[Override]
    public function deleteItem(string $key): bool
    {
        ++$this->deletes;

        return false;
    }

    #[Override]
    public function deleteItems(array $keys): bool
    {
        $this->deletes += \count($keys);

        return false;
    }

    #[Override]
    public function save(CacheItemInterface $item): bool
    {
        return $this->pool->save($item);
    }

    #[Override]
    public function saveDeferred(CacheItemInterface $item): bool
    {
        return $this->pool->saveDeferred($item);
    }

    #[Override]
    public function commit(): bool
    {
        return $this->pool->commit();
    }
}
