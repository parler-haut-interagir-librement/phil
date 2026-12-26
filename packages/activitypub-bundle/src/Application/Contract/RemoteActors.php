<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Contract;

use Phil\ActivitypubBundle\Domain\Exception\InvalidDocument;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\RemoteActor;

/**
 * The reading of the actors of other servers.
 */
interface RemoteActors
{
    /**
     * @param Address $address the actor, or one of its keys, whose fragment is left out of the request
     *
     * @throws RemoteUnreachable when the server does not answer with a document
     * @throws InvalidDocument   when the document is not the actor read
     */
    public function fetch(Address $address): RemoteActor;
}
