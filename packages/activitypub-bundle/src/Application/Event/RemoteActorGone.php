<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application\Event;

use Phil\ActivitypubBundle\Domain\ValueObject\Address;

/**
 * An actor of another server is gone, and the bundle forgot it: erase what the application kept of it, its replies first.
 */
final readonly class RemoteActorGone
{
    public function __construct(
        public Address $actor,
    ) {
    }
}
