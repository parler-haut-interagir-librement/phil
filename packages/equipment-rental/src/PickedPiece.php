<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;

/**
 * An item of the stockroom chosen at the counter for a rental: the unit whose label was scanned, or so many pieces.
 */
final readonly class PickedPiece
{
    /**
     * @throws InvalidRental when the item is not an identifier or the quantity is out of bounds
     */
    public function __construct(
        public string $item,
        public int $quantity = 1,
        public Evidence $evidence = new Evidence(),
    ) {
        Field::identifier($item, 'item picked');
        Field::quantity($quantity);
    }
}
