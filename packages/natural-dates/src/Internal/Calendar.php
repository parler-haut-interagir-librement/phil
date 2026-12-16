<?php

declare(strict_types=1);

namespace Phil\NaturalDates\Internal;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Days as wall-clock dates of one timezone: arithmetic on days never drifts by an hour across a change of time.
 *
 * @internal
 */
final class Calendar
{
    public static function day(int $year, int $month, int $day, DateTimeZone $timezone): DateTimeImmutable
    {
        return new DateTimeImmutable('@0')
            ->setTimezone($timezone)
            ->setDate($year, $month, $day)
            ->setTime(0, 0);
    }

    public static function dayOf(DateTimeImmutable $moment): DateTimeImmutable
    {
        return self::addDays($moment, 0);
    }

    public static function addDays(DateTimeImmutable $day, int $days): DateTimeImmutable
    {
        return $day->setDate(self::year($day), self::month($day), self::dayOfMonth($day) + $days)->setTime(0, 0);
    }

    /**
     * The first day of the month $months after the month of $day.
     */
    public static function addMonths(DateTimeImmutable $day, int $months): DateTimeImmutable
    {
        return $day->setDate(self::year($day), self::month($day) + $months, 1)->setTime(0, 0);
    }

    /**
     * The wall-clock time on a day, or null when a change to daylight saving time skips it.
     */
    public static function at(DateTimeImmutable $day, int $minutes): ?DateTimeImmutable
    {
        $moment = $day->setTime(intdiv($minutes, 60), $minutes % 60);

        return 60 * self::hour($moment) + self::minute($moment) === $minutes ? $moment : null;
    }

    /**
     * The Monday that starts the week of $day, as ISO 8601 counts weeks.
     */
    public static function monday(DateTimeImmutable $day): DateTimeImmutable
    {
        return self::addDays($day, 1 - self::weekday($day));
    }

    public static function year(DateTimeInterface $moment): int
    {
        return (int) $moment->format('Y');
    }

    public static function month(DateTimeInterface $moment): int
    {
        return (int) $moment->format('n');
    }

    public static function dayOfMonth(DateTimeInterface $moment): int
    {
        return (int) $moment->format('j');
    }

    public static function daysInMonth(DateTimeInterface $moment): int
    {
        return (int) $moment->format('t');
    }

    /**
     * 1 for Monday, 7 for Sunday.
     */
    public static function weekday(DateTimeInterface $moment): int
    {
        return (int) $moment->format('N');
    }

    public static function hour(DateTimeInterface $moment): int
    {
        return (int) $moment->format('G');
    }

    public static function minute(DateTimeInterface $moment): int
    {
        return (int) $moment->format('i');
    }
}
