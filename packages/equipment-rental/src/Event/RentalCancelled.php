<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Event;

/**
 * A rental was cancelled: a deposit held for it is still to be released.
 */
final readonly class RentalCancelled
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
