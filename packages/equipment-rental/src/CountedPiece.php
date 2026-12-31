<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\EquipmentRental\Exception\InvalidRental;

/**
 * Pieces counted at the return, in one condition: eleven chairs in good condition and one damaged are two of these.
 */
final readonly class CountedPiece
{
    /**
     * @throws InvalidRental when the item is not an identifier or the quantity is out of bounds
     */
    public function __construct(
        public string $item,
        public int $quantity = 1,
        public PieceCondition $condition = PieceCondition::Good,
        public Evidence $evidence = new Evidence(),
    ) {
        Field::identifier($item, 'item counted');
        Field::quantity($quantity);
    }
}
