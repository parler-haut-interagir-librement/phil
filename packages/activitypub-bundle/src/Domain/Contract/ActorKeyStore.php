<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\Contract;

use Phil\ActivitypubBundle\Domain\ValueObject\ActorKey;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * The keys of the actors of the site.
 */
interface ActorKeyStore
{
    /**
     * The key of the highest number.
     */
    public function current(Address $actor): ?ActorKey;

    /**
     * @return bool false when the actor has a key of this number already, which another process made meanwhile
     */
    public function add(ActorKey $key): bool;

    /**
     * Erases the keys of the actor of a lower number.
     */
    public function removeBefore(Address $actor, int $number): void;

    public function removeAll(Address $actor): void;
}
