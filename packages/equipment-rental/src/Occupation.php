<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\Reservation\Interval;

/**
 * Pieces of an equipment that are not free for a span, why, and because of which rental.
 */
final readonly class Occupation
{
    public function __construct(
        public string $rental,
        public OccupationKind $kind,
        public Interval $interval,
        public int $quantity,
    ) {
    }
}
