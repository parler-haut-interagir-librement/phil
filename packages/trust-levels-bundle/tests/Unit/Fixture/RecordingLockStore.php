<?php

declare(strict_types=1);

namespace Phil\TrustLevelsBundle\Tests\Unit\Fixture;

use Override;
use Symfony\Component\Lock\Exception\LockConflictedException;
use Symfony\Component\Lock\Key;
use Symfony\Component\Lock\PersistingStoreInterface;

/**
 * A lock store that grants every lock, after the conflicts it is told to raise, and records the resource of each, with the lifetime the lock asks for.
 */
final class RecordingLockStore implements PersistingStoreInterface
{
    /** @var list<array{string, float}> */
    public array $keys = [];

    /**
     * @var int how many of the next saves a competitor wins, the lock being refused to them
     */
    public int $conflicts = 0;

    /**
     * @var int how many locks were deleted from the store
     */
    public int $deletes = 0;

    /** @var array<string, true> */
    private array $held = [];

    public function heldCount(): int
    {
        return \count($this->held);
    }

    #[Override]
    public function save(Key $key): void
    {
        if ($this->conflicts > 0) {
            --$this->conflicts;

            throw new LockConflictedException();
        }

        $this->held[(string) $key] = true;
    }

    #[Override]
    public function delete(Key $key): void
    {
        ++$this->deletes;
        unset($this->held[(string) $key]);
    }

    #[Override]
    public function exists(Key $key): bool
    {
        return isset($this->held[(string) $key]);
    }

    #[Override]
    public function putOffExpiration(Key $key, float $ttl): void
    {
        $this->keys[] = [(string) $key, $ttl];
    }
}
