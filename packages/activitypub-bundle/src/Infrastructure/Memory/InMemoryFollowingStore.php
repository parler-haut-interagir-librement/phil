<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Memory;

use Phil\ActivitypubBundle\Domain\Contract\FollowingStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Following;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The actors followed, kept in memory for tests and for trying the bundle out.
 */
final class InMemoryFollowingStore implements FollowingStore, ResetInterface
{
    /** @var array<string, array<string, Following>> by local actor, then by remote actor */
    private array $following = [];

    public function save(Following $following): void
    {
        $this->following[$following->local->value][$following->remote->value] = $following;
    }

    public function find(Address $local, Address $remote): ?Following
    {
        return $this->following[$local->value][$remote->value] ?? null;
    }

    public function byFollow(Address $follow): ?Following
    {
        foreach ($this->following as $followed) {
            foreach ($followed as $following) {
                if ($following->follow->equals($follow)) {
                    return $following;
                }
            }
        }

        return null;
    }

    public function followedBy(Address $local): array
    {
        return array_values($this->following[$local->value] ?? []);
    }

    public function remove(Address $local, Address $remote): void
    {
        unset($this->following[$local->value][$remote->value]);
    }

    public function removeRemote(Address $remote): void
    {
        foreach (array_keys($this->following) as $local) {
            unset($this->following[$local][$remote->value]);
        }
    }

    public function removeAll(Address $local): void
    {
        unset($this->following[$local->value]);
    }

    public function reset(): void
    {
        $this->following = [];
    }
}
