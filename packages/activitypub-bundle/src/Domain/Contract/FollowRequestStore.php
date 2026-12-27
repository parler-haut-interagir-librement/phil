<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Contract;

use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\FollowRequest;

/**
 * The follows that wait for an actor of the site to accept them.
 */
interface FollowRequestStore
{
    /**
     * Keeps the request, or replaces the one the same actor made before.
     */
    public function hold(Address $local, FollowRequest $request): void;

    public function find(Address $local, Address $follower): ?FollowRequest;

    /**
     * @param positive-int $limit
     *
     * @return list<FollowRequest> the oldest first
     */
    public function pending(Address $local, int $limit): array;

    public function remove(Address $local, Address $follower): void;

    /**
     * Forgets an actor of another server that is gone.
     */
    public function removeFollower(Address $follower): void;

    public function removeAll(Address $local): void;
}
