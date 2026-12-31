<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Event;

/**
 * A returned rental was settled: its settlement gives what is still due.
 */
final readonly class RentalSettled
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
