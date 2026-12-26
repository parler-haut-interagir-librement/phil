<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Infrastructure\Memory;

use Phil\ActivitypubBundle\Domain\Contract\FollowRequestStore;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\FollowRequest;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The follows to approve, kept in memory for tests and for trying the bundle out.
 */
final class InMemoryFollowRequestStore implements FollowRequestStore, ResetInterface
{
    /** @var array<string, array<string, FollowRequest>> by local actor, then by follower */
    private array $requests = [];

    public function hold(Address $local, FollowRequest $request): void
    {
        $this->requests[$local->value][$request->follower->actor->value] = $request;
    }

    public function find(Address $local, Address $follower): ?FollowRequest
    {
        return $this->requests[$local->value][$follower->value] ?? null;
    }

    public function pending(Address $local, int $limit): array
    {
        $requests = $this->requests[$local->value] ?? [];
        usort($requests, static fn (FollowRequest $a, FollowRequest $b): int => $a->askedAt <=> $b->askedAt);

        return \array_slice($requests, 0, $limit);
    }

    public function remove(Address $local, Address $follower): void
    {
        unset($this->requests[$local->value][$follower->value]);
    }

    public function removeFollower(Address $follower): void
    {
        foreach (array_keys($this->requests) as $local) {
            unset($this->requests[$local][$follower->value]);
        }
    }

    public function removeAll(Address $local): void
    {
        unset($this->requests[$local->value]);
    }

    public function reset(): void
    {
        $this->requests = [];
    }
}
