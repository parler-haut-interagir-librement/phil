<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;

/**
 * So many pieces of an equipment.
 */
final readonly class RentalLine
{
    /**
     * @throws InvalidRental when the equipment is not an identifier or the quantity is out of bounds
     */
    public function __construct(
        public string $equipment,
        public int $quantity = 1,
    ) {
        Field::identifier($equipment, 'equipment of a line');
        Field::quantity($quantity);
    }
}
