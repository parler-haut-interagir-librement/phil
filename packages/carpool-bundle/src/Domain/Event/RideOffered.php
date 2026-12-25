<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Event;

/**
 * A driver offered a ride.
 */
final readonly class RideOffered
{
    public function __construct(
        public string $event,
        public string $ride,
    ) {
    }
}
