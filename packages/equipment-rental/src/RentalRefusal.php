<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

use DateTimeImmutable;
use Phil\Reservation\Violation;

/**
 * A reason a rental is refused: for one equipment, or for the whole rental when no equipment is named.
 */
final readonly class RentalRefusal
{
    /**
     * @param list<string>       $conflicts the identifiers of the rentals that hold pieces of the equipment then
     * @param ?DateTimeImmutable $readyAt   when the last piece is ready, if only a turnaround not finished keeps them:
     *                                      the counter may hand them over anyway
     */
    public function __construct(
        public Violation $violation,
        public ?string $equipment = null,
        public array $conflicts = [],
        public ?DateTimeImmutable $readyAt = null,
    ) {
    }
}
