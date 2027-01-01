<?php

declare(strict_types=1);

namespace Phil\EquipmentRental\Event;

/**
 * Pieces of a rental came back or were written off: all that was left of it when it is complete.
 */
final readonly class PiecesReturned
{
    /**
     * @param ?string $reference what the rental goes with: a reservation, an order
     */
    public function __construct(
        public string $rental,
        public bool $complete,
        public ?string $reference = null,
    ) {
    }
}
