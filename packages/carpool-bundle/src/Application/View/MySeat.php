<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\View;

/**
 * Seats a member asked for, or was proposed.
 */
final readonly class MySeat
{
    public function __construct(
        public string $request,
        public int $seats,
        public RideCard $ride,
    ) {
    }
}
