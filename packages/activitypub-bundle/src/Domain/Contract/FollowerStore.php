<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Contract;

use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Follower;

/**
 * The followers of each actor of the site.
 */
interface FollowerStore
{
    /**
     * Adds the follower, or replaces its inboxes when it already follows.
     */
    public function add(Address $local, Follower $follower): void;

    public function remove(Address $local, Address $follower): void;

    /**
     * @return list<Follower>
     */
    public function followersOf(Address $local): array;

    public function has(Address $local, Address $follower): bool;

    public function countOf(Address $local): int;

    /**
     * Forgets an actor of another server that is gone, whoever it followed.
     */
    public function removeFollower(Address $follower): void;

    public function removeAll(Address $local): void;
}
