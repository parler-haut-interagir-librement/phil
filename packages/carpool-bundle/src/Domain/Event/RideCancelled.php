<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Event;

/**
 * A ride no longer takes place. It is deleted already: `ride` finds nothing.
 */
final readonly class RideCancelled
{
    /**
     * @param list<string> $passengers the members accepted in it, waiting for an answer or proposed a place
     */
    public function __construct(
        public string $event,
        public string $ride,
        public string $driver,
        public array $passengers,
    ) {
    }
}
