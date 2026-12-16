<?php

declare(strict_types=1);

namespace Phil\NaturalDates;

/**
 * How precisely the text names its time: an imprecise date stays a period, from its start to its end.
 */
enum Precision: string
{
    case Minute = 'minute';
    case PartOfDay = 'part-of-day';
    case Day = 'day';
    case Days = 'days';
    case Week = 'week';
    case Month = 'month';
    case Season = 'season';
    case Year = 'year';
}
