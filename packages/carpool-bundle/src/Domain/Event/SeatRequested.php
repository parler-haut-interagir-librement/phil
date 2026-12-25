<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Event;

/**
 * A passenger asks for seats, which the driver has to answer.
 */
final readonly class SeatRequested
{
    public function __construct(
        public string $event,
        public string $ride,
        public string $request,
        public string $driver,
    ) {
    }
}
