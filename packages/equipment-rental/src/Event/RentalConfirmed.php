<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Event;

/**
 * A rental is booked.
 */
final readonly class RentalConfirmed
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
