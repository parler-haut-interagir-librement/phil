<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain;

/**
 * How much of a date is known, from the century to the minute.
 */
enum Precision: string
{
    case Century = 'century';
    case Decade = 'decade';
    case Year = 'year';
    case Season = 'season';
    case Month = 'month';
    case Day = 'day';
    case Minute = 'minute';

    /**
     * Its rank, the coarsest first: a coarser date sorts before a finer one that starts at the same minute.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Century => 0,
            self::Decade => 1,
            self::Year => 2,
            self::Season => 3,
            self::Month => 4,
            self::Day => 5,
            self::Minute => 6,
        };
    }
}
