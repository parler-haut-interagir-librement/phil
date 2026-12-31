<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use Phil\Stockroom\Holding;

/**
 * A line of what to gather before a rental leaves: the equipment, how many pieces, and the containers they are in.
 */
final readonly class PreparationLine
{
    /**
     * @param list<Holding> $sources   the containers, item by item in the order of the equipment, each item's home first
     * @param int           $available the pieces that may leave now
     */
    public function __construct(
        public string $equipment,
        public string $name,
        public int $quantity,
        public array $sources,
        public int $available,
    ) {
    }

    public function isShort(): bool
    {
        return $this->available < $this->quantity;
    }
}
