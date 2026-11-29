<?php

declare(strict_types=1);

namespace Phil\Milestones;

use DateTimeImmutable;

/**
 * The counter of a goal whose value the library can work out itself: the day of the goal.
 */
final class Counter
{
    private function __construct()
    {
    }

    /**
     * The day of a goal that starts at `$start`, counted in calendar days of the start's time zone: 0 before the
     * start, 1 from the start to the end of that day, 2 the next day, and so on, whatever the length of the days
     * across a change of offset.
     */
    public static function dayOf(DateTimeImmutable $start, DateTimeImmutable $now): int
    {
        if ($now < $start) {
            return 0;
        }

        $firstDay = $start->setTime(0, 0);
        $today = $now->setTimezone($start->getTimezone())->setTime(0, 0);

        return (int) $firstDay->diff($today)->format('%a') + 1;
    }
}
