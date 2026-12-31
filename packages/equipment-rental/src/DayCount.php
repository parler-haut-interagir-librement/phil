<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

/**
 * How a shop counts the days it bills. The values are stable: an application keeps them and translates them.
 */
enum DayCount: string
{
    /** Each day of the calendar the rental touches, its first and its last included. */
    case Calendar = 'calendar';

    /** Each 24 hours started since the start of the rental, in elapsed time: a clock change moves the hour they end. */
    case TwentyFourHours = 'twenty_four_hours';
}
