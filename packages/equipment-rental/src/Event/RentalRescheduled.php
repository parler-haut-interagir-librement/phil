<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Event;

/**
 * A rental moved, was extended or changed its equipments.
 */
final readonly class RentalRescheduled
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
