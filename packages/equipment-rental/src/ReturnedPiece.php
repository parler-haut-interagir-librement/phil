<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use DateTimeImmutable;
use Phil\EquipmentRental\Exception\InvalidRental;

/**
 * Pieces of an item that ended their rental: when, and in which condition.
 */
final readonly class ReturnedPiece
{
    /**
     * @throws InvalidRental when a value is out of bounds
     */
    public function __construct(
        public string $equipment,
        public string $item,
        public int $quantity,
        public PieceCondition $condition,
        public DateTimeImmutable $at,
        public Evidence $evidence = new Evidence(),
    ) {
        Field::identifier($equipment, 'equipment returned');
        Field::identifier($item, 'item returned');
        Field::quantity($quantity);
    }
}
