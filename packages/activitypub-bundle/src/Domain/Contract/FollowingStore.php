<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Contract;

use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Following;

/**
 * The actors of other servers that the actors of the site follow.
 */
interface FollowingStore
{
    /**
     * Adds the follow, or replaces the one of the same two actors.
     */
    public function save(Following $following): void;

    public function find(Address $local, Address $remote): ?Following;

    public function byFollow(Address $follow): ?Following;

    /**
     * @return list<Following> accepted or not
     */
    public function followedBy(Address $local): array;

    public function remove(Address $local, Address $remote): void;

    /**
     * Forgets an actor of another server that is gone.
     */
    public function removeRemote(Address $remote): void;

    public function removeAll(Address $local): void;
}
