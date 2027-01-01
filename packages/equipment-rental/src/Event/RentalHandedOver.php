<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Event;

/**
 * The pieces of a rental left with its renter.
 */
final readonly class RentalHandedOver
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
