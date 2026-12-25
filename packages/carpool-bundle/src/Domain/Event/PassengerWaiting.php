<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Event;

/**
 * A member joined the list of the passengers without a ride.
 */
final readonly class PassengerWaiting
{
    public function __construct(
        public string $event,
        public string $waiting,
    ) {
    }
}
