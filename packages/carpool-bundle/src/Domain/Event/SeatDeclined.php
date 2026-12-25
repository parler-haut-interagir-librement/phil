<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Event;

/**
 * The driver said no to a passenger, or took back the seats they gave when `wasAccepted`.
 */
final readonly class SeatDeclined
{
    public function __construct(
        public string $event,
        public string $ride,
        public string $request,
        public string $passenger,
        public bool $wasAccepted,
    ) {
    }
}
