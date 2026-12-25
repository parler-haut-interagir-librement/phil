<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Event;

/**
 * The driver gave their seats to a passenger.
 */
final readonly class SeatAccepted
{
    public function __construct(
        public string $event,
        public string $ride,
        public string $request,
        public string $passenger,
    ) {
    }
}
