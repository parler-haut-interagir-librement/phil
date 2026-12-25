<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Event;

/**
 * A passenger gave their seats back, or no longer asks for them. The request is deleted already.
 */
final readonly class SeatWithdrawn
{
    public function __construct(
        public string $event,
        public string $ride,
        public string $request,
        public string $driver,
        public bool $wasAccepted,
    ) {
    }
}
