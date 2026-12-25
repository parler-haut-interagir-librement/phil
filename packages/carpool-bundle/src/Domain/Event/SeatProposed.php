<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Event;

/**
 * The team of the event offers a place to someone waiting, who has to answer.
 */
final readonly class SeatProposed
{
    public function __construct(
        public string $event,
        public string $ride,
        public string $request,
        public string $passenger,
    ) {
    }
}
