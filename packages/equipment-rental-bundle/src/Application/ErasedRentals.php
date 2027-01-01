<?php

declare(strict_types=1);

namespace Phil\EquipmentRentalBundle\Application;

/**
 * What the erasure of a person did to their rentals.
 */
final readonly class ErasedRentals
{
    /**
     * @param int $erased  the rentals that forgot the person
     * @param int $waiting those that keep the person until they are closed and settled
     */
    public function __construct(
        public int $erased,
        public int $waiting,
    ) {
    }
}
