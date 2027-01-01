<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

/**
 * An equipment on one day of the shop's calendar, each number at its highest in the day but `free`, at its lowest.
 */
final readonly class EquipmentDay
{
    /**
     * @param string $date       as `Y-m-d`
     * @param int    $rented     the pieces with renters
     * @param int    $turnaround the pieces prepared before a rental or put back in shape after one
     * @param int    $free       the pieces free all day
     * @param int    $missing    the pieces promised beyond what is left, after a loss or a breakage
     */
    public function __construct(
        public string $date,
        public int $rented,
        public int $turnaround,
        public int $free,
        public int $missing,
    ) {
    }
}
