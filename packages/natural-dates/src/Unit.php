<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

/**
 * A unit of time a language names: "in 3 days", "next week", "this weekend".
 */
enum Unit: string
{
    case Minute = 'minute';
    case Hour = 'hour';
    case Day = 'day';
    case Week = 'week';
    case Weekend = 'weekend';
    case Month = 'month';
    case Year = 'year';
}
