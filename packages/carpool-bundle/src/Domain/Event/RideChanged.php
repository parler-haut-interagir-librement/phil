<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Event;

/**
 * A driver changed a ride: its time, its area, its meeting point, its seats or what it costs.
 */
final readonly class RideChanged
{
    /**
     * @param list<string> $passengers the members accepted in it
     */
    public function __construct(
        public string $event,
        public string $ride,
        public array $passengers,
    ) {
    }
}
