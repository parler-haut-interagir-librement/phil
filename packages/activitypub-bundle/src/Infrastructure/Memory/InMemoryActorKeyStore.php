<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Memory;

use Phil\ActivitypubBundle\Domain\Contract\ActorKeyStore;
use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * The keys of the actors, kept in memory for tests: each process makes its own.
 */
final class InMemoryActorKeyStore implements ActorKeyStore
{
    /** @var array<string, array<int, ActorKey>> by actor, then by number */
    private array $keys = [];

    public function current(Address $actor): ?ActorKey
    {
        $keys = $this->keys[$actor->value] ?? [];

        return [] === $keys ? null : $keys[max(array_keys($keys))];
    }

    public function add(ActorKey $key): bool
    {
        if (isset($this->keys[$key->actor->value][$key->number])) {
            return false;
        }

        $this->keys[$key->actor->value][$key->number] = $key;

        return true;
    }

    public function removeBefore(Address $actor, int $number): void
    {
        $this->keys[$actor->value] = array_filter($this->keys[$actor->value] ?? [], static fn (int $kept): bool => $kept >= $number, \ARRAY_FILTER_USE_KEY);
    }

    public function removeAll(Address $actor): void
    {
        unset($this->keys[$actor->value]);
    }
}
