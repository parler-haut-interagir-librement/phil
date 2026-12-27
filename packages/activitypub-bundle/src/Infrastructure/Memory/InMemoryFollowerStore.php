<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Memory;

use Phil\ActivitypubBundle\Domain\Contract\FollowerStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The followers kept in memory, for tests and for trying the bundle out: they are lost at the end of the process.
 */
final class InMemoryFollowerStore implements FollowerStore, ResetInterface
{
    /** @var array<string, array<string, Follower>> by local actor, then by follower */
    private array $followers = [];

    public function add(Address $local, Follower $follower): void
    {
        $this->followers[$local->value][$follower->actor->value] = $follower;
    }

    public function remove(Address $local, Address $follower): void
    {
        unset($this->followers[$local->value][$follower->value]);
    }

    public function followersOf(Address $local): array
    {
        return array_values($this->followers[$local->value] ?? []);
    }

    public function has(Address $local, Address $follower): bool
    {
        return isset($this->followers[$local->value][$follower->value]);
    }

    public function countOf(Address $local): int
    {
        return \count($this->followers[$local->value] ?? []);
    }

    public function removeFollower(Address $follower): void
    {
        foreach (array_keys($this->followers) as $local) {
            unset($this->followers[$local][$follower->value]);
        }
    }

    public function removeAll(Address $local): void
    {
        unset($this->followers[$local->value]);
    }

    public function reset(): void
    {
        $this->followers = [];
    }
}
