<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Event;

/**
 * A hold expired unconfirmed: a deposit held for it is still to be released.
 */
final readonly class RentalExpired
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
