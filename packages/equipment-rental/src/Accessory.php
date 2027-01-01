<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;

/**
 * Pieces of an equipment that go with a resource booked elsewhere — the projector of a room, the box of a game table —:
 * required, and always booked with it, or offered as a choice.
 */
final readonly class Accessory
{
    /**
     * @throws InvalidRental when the equipment is not an identifier or the quantity is out of bounds
     */
    public function __construct(
        public string $equipment,
        public int $quantity = 1,
        public bool $required = true,
    ) {
        new RentalLine($equipment, $quantity);
    }
}
