<?php

declare(strict_types=1);

namespace Phil\Spaces;

use Phil\Spaces\Contract\SpaceStoreInterface;
use Phil\Spaces\Exception\ConcurrentModification;

/**
 * Keeps the spaces in memory, for tests and scripts; a request-scoped application uses a store of its database.
 */
final class InMemorySpaceStore implements SpaceStoreInterface
{
    /** @var array<string, SpaceState> by space key */
    private array $states = [];

    public function find(SpaceRef $space): ?SpaceState
    {
        return $this->states[$space->key()] ?? null;
    }

    public function save(SpaceState $state, int $expectedVersion): void
    {
        $key = $state->space->key();
        $stored = $this->states[$key]->version ?? 0;

        if ($stored !== $expectedVersion) {
            throw ConcurrentModification::because(\sprintf('The space "%s" is at version %d, not %d.', $key, $stored, $expectedVersion));
        }

        $this->states[$key] = $state;
    }

    public function remove(SpaceRef $space): void
    {
        unset($this->states[$space->key()]);
    }
}
