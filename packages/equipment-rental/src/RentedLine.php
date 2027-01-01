<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;
use Phil\Money\Money;

/**
 * A line of a rental with its terms, as they were when it was booked: changing the deposit or the late fee of an
 * equipment does not change the rentals already made.
 */
final readonly class RentedLine
{
    /**
     * @param ?Money   $deposit for one piece
     * @param ?LateFee $lateFee for one piece
     *
     * @throws InvalidRental when the equipment is not an identifier or the quantity is out of bounds
     */
    public function __construct(
        public string $equipment,
        public int $quantity,
        public ?Money $deposit = null,
        public ?LateFee $lateFee = null,
    ) {
        new RentalLine($equipment, $quantity);
    }
}
