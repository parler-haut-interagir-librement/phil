<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;

/**
 * Pieces of an item that left with a rental, and for which of its equipments.
 */
final readonly class HandedPiece
{
    /**
     * @throws InvalidRental when a value is out of bounds
     */
    public function __construct(
        public string $equipment,
        public string $item,
        public int $quantity,
        public Evidence $evidence = new Evidence(),
    ) {
        Field::identifier($equipment, 'equipment handed over');
        Field::identifier($item, 'item handed over');
        Field::quantity($quantity);
    }
}
