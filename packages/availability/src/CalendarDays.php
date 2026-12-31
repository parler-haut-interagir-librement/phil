<?php

declare(strict_types=1);

namespace Phil\Availability;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Availability\Exception\InvalidDay;
use Phil\Availability\Internal\Text;
use Phil\Reservation\Interval;

/**
 * Days of the calendar, written as `Y-m-d`, and the span they are on a clock. A day goes from its midnight to the next
 * one, 23 or 25 hours apart when the clock changes; where midnight does not exist that day, it starts with the first
 * time that does.
 */
final class CalendarDays
{
    public const string FIRST = '1000-01-01';

    public const string LAST = '9998-12-31';

    private function __construct()
    {
    }

    /**
     * The span from the start of a day to the end of another, both included.
     *
     * @throws InvalidDay when a day is not one, or the last comes before the first
     */
    public static function interval(string $first, string $last, DateTimeZone $timezone): Interval
    {
        self::check($first);
        $next = self::shift($last, 1);

        if ($last < $first) {
            throw self::reversed($first, $last);
        }

        $start = self::midnight($first, $timezone);
        $end = self::midnight($next, $timezone);

        if ($end <= $start) {
            throw InvalidDay::because(\sprintf('The clock of %s skipped %s.', $timezone->getName(), $first));
        }

        return new Interval($start, $end);
    }

    /**
     * The day a moment is on, on a clock.
     */
    public static function of(DateTimeImmutable $moment, DateTimeZone $timezone): string
    {
        return $moment->setTimezone($timezone)->format('Y-m-d');
    }

    /**
     * The day so many days later, or earlier when negative.
     *
     * @throws InvalidDay when the day is not one
     */
    public static function shift(string $day, int $days): string
    {
        self::check($day);

        return self::midnight($day, new DateTimeZone('UTC'))->modify(\sprintf('%+d days', $days))->format('Y-m-d');
    }

    /**
     * The number of days from one to another, both included, whatever a clock does between them.
     *
     * @throws InvalidDay when a day is not one, or the last comes before the first
     */
    public static function count(string $first, string $last): int
    {
        self::check($first);
        self::check($last);

        if ($last < $first) {
            throw self::reversed($first, $last);
        }

        $utc = new DateTimeZone('UTC');

        return self::midnight($first, $utc)->diff(self::midnight($last, $utc))->days + 1;
    }

    /**
     * The first moment of a day on a clock; that of the next day when the clock skipped it whole.
     *
     * @throws InvalidDay when the day is not one
     */
    public static function midnight(string $day, DateTimeZone $timezone): DateTimeImmutable
    {
        // On a NUL byte, `createFromFormat()` throws a ValueError in place of returning false.
        $utc = str_contains($day, "\0") ? false : DateTimeImmutable::createFromFormat('!Y-m-d', $day, new DateTimeZone('UTC'));

        if (false === $utc || $utc->format('Y-m-d') !== $day) {
            throw self::unreadable($day);
        }

        return new DateTimeImmutable($day, $timezone);
    }

    /**
     * @throws InvalidDay when the day is not one, or is out of the years 1000 to 9998
     */
    public static function check(string $day): void
    {
        self::midnight($day, new DateTimeZone('UTC'));

        if ($day < self::FIRST || $day > self::LAST) {
            throw self::unreadable($day);
        }
    }

    private static function reversed(string $first, string $last): InvalidDay
    {
        return InvalidDay::because(\sprintf('The last day, %s, comes before the first, %s.', $last, $first));
    }

    private static function unreadable(string $day): InvalidDay
    {
        return InvalidDay::because(\sprintf('A day is written as Y-m-d, from %s to %s, not "%s".', self::FIRST, self::LAST, Text::line($day, 40)));
    }
}
