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
            self::Month => 3,
            self::Day => 4,
            self::Minute => 5,
        };
    }
}
