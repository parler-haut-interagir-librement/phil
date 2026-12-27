<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Contract;

use Phil\ActivitypubBundle\Application\LocalActor;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * The actors of the site, written by the application: its members who turned federation on (it is off by default),
 * its groups, sections and tags. An actor it does not return does not exist for the Fediverse.
 */
interface LocalActors
{
    public function byUsername(string $username): ?LocalActor;

    public function byId(Address $id): ?LocalActor;
}
