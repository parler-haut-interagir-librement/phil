<?php

declare(strict_types=1);

namespace Phil\McpBundle\Tests\Fixture;

use Override;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\InMemoryStore;

/**
 * A lock store whose first lock is taken by another process, as if it released it right after.
 */
final class BusyOnceStore implements PersistingStoreInterface
{
    public int $conflicts = 0;

    public function __construct(
        public readonly InMemoryStore $inner = new InMemoryStore(),
    ) {
    }

    #[Override]
    public function save(Key $key): void
    {
        if (0 === $this->conflicts++) {
            throw new LockConflictedException();
        }

        $this->inner->save($key);
    }

    #[Override]
    public function delete(Key $key): void
    {
        $this->inner->delete($key);
    }

    #[Override]
    public function exists(Key $key): bool
    {
        return $this->inner->exists($key);
    }

    #[Override]
    public function putOffExpiration(Key $key, float $ttl): void
    {
        $this->inner->putOffExpiration($key, $ttl);
    }
}
