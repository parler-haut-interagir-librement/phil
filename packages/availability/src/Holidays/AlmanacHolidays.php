<?php

declare(strict_types=1);

namespace Phil\Availability\Holidays;

use DateTimeZone;
use Phil\Almanac\Almanac;
use Phil\Almanac\ComputedDate;
use Phil\Almanac\Exception\OutOfRange;
use Phil\Availability\CalendarDays;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Exception\InvalidHoliday;
use Phil\Availability\Internal\Text;

/**
 * Holidays computed by `phil/almanac`: no network, no last state to keep. The key of a holiday is that of its
 * definition, the same every year.
 */
final class AlmanacHolidays
{
    private function __construct()
    {
    }

    /**
     * The dates of an almanac that have a day from one to another, both included. An instant of the sky closes the day
     * it falls on.
     *
     * @param DateTimeZone      $timezone the almanac's
     * @param list<string>|null $tags     only the dates with one of these tags
     *
     * @return list<Holiday>
     *
     * @throws InvalidDay     when a day is not one, the last comes before the first, or a rule cannot compute these years
     * @throws InvalidHoliday when a title is not a name
     */
    public static function between(Almanac $almanac, string $first, string $last, DateTimeZone $timezone, ?array $tags = null): array
    {
        $period = CalendarDays::interval($first, $last, $timezone);

        try {
            $dates = $almanac->between($period->start, $period->end, $tags);
        } catch (OutOfRange $outOfRange) {
            throw InvalidDay::because($outOfRange->getMessage());
        }

        return array_map(static fn (ComputedDate $date): Holiday => new Holiday(
            $date->definition->key,
            Text::line($date->definition->title, Holiday::MAX_NAME_LENGTH),
            CalendarDays::of($date->span->start, $timezone),
            min(CalendarDays::count(CalendarDays::of($date->span->start, $timezone), CalendarDays::of($date->span->end, $timezone)), Holiday::MAX_DAYS),
        ), $dates);
    }
}
