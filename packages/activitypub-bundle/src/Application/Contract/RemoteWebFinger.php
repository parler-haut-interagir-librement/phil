<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Contract;

use Phil\ActivitypubBundle\Domain\Exception\ActorNotFound;
use Phil\ActivitypubBundle\Domain\Exception\RemoteUnreachable;
use Phil\ActivitypubBundle\Domain\ValueObject\Address;
use Phil\ActivitypubBundle\Domain\ValueObject\Handle;

/**
 * The WebFinger answers of other servers.
 */
interface RemoteWebFinger
{
    /**
     * @return Address the address of the actor that goes by the handle
     *
     * @throws ActorNotFound     when the server knows no actor by it
     * @throws RemoteUnreachable when the server does not answer
     */
    public function resolve(Handle $handle): Address;
}
