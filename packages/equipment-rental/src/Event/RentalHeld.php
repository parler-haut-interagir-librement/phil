<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Event;

/**
 * Pieces are kept for a rental until its hold expires.
 */
final readonly class RentalHeld
{
    /**
     * @param ?string $reference what the rental goes with: a reservation, an order
     */
    public function __construct(
        public string $rental,
        public ?string $reference = null,
    ) {
    }
}
