<?php

declare(strict_types=1);

namespace Phil\Shifts\Hours;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Shifts\Exception\InvalidShift;

/**
 * A wall-clock time in a time zone, as a coordinator or a punch clock writes it, turned into an instant in UTC.
 *
 * When the clocks fall back, the repeated hour names two instants: the occurrence chosen picks one, and
 * `occurrenceOf()` tells, for a report, which one an instant is. When they spring forward, the skipped hour names
 * none: such a time is refused rather than moved, since nobody punched at it.
 */
final class LocalTime
{
    /** The transitions searched on each side of a time: wider than any change of offset. */
    private const int SEARCH_SECONDS = 2 * 86400;

    private function __construct()
    {
    }

    /**
     * @param string $date a date, `YYYY-MM-DD`
     * @param string $time a time, `HH:MM`
     *
     * @throws InvalidShift when the date or the time is not one, or the time is skipped in the zone that day
     */
    public static function resolve(string $date, string $time, DateTimeZone $zone, Occurrence $occurrence = Occurrence::Earlier): DateTimeImmutable
    {
        $instants = self::instants($date, $time, $zone);

        if ([] === $instants) {
            throw InvalidShift::because('The time is skipped in the time zone that day, when the clocks spring forward.');
        }

        return Occurrence::Later === $occurrence ? $instants[\count($instants) - 1] : $instants[0];
    }

    /**
     * Whether the time names two instants that day: the hour repeated when the clocks fall back.
     *
     * @throws InvalidShift when the date or the time is not one
     */
    public static function isRepeated(string $date, string $time, DateTimeZone $zone): bool
    {
        return \count(self::instants($date, $time, $zone)) > 1;
    }

    /**
     * Which occurrence of its local time the instant is, or null when that time names only this instant.
     */
    public static function occurrenceOf(DateTimeImmutable $instant, DateTimeZone $zone): ?Occurrence
    {
        $local = $instant->setTimezone($zone);
        $instants = self::instants($local->format('Y-m-d'), $local->format('H:i'), $zone);

        if (\count($instants) < 2) {
            return null;
        }

        return $instants[0]->getTimestamp() === $instant->getTimestamp() ? Occurrence::Earlier : Occurrence::Later;
    }

    /**
     * The instant as the zone's clock shows it, with its offset, which tells the occurrence of a repeated time apart:
     * `2026-11-01 01:45 -05:00`.
     */
    public static function format(DateTimeImmutable $instant, DateTimeZone $zone): string
    {
        return $instant->setTimezone($zone)->format('Y-m-d H:i P');
    }

    /**
     * @throws InvalidShift when the date is not one
     */
    public static function date(string $date): DateTimeImmutable
    {
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date, new DateTimeZone('UTC'));

        if (false === $parsed || $parsed->format('Y-m-d') !== $date) {
            throw InvalidShift::because('A date is written YYYY-MM-DD.');
        }

        return $parsed;
    }

    /**
     * @param string $time a time, `HH:MM`
     *
     * @throws InvalidShift when the time is not one
     */
    public static function time(string $time): string
    {
        if (1 !== preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $time)) {
            throw InvalidShift::because('A time is written HH:MM, from 00:00 to 23:59.');
        }

        return $time;
    }

    /**
     * The instants, in UTC and in order, at which the zone's clock shows the time that day: none in a skipped hour,
     * two in a repeated one. Each offset the zone has around that day is tried, and kept when the zone has it at the
     * instant it gives.
     *
     * @return list<DateTimeImmutable>
     *
     * @throws InvalidShift when the date or the time is not one
     */
    private static function instants(string $date, string $time, DateTimeZone $zone): array
    {
        $wall = self::date($date)->modify(self::time($time))->getTimestamp();
        $offsets = [$zone->getOffset(new DateTimeImmutable('@'.$wall))];

        // A zone given as an offset, `+02:00`, or an abbreviation has no location, and getTransitions() returns false.
        if (false !== $zone->getLocation()) {
            foreach ($zone->getTransitions($wall - self::SEARCH_SECONDS, $wall + self::SEARCH_SECONDS) as $transition) {
                $offsets[] = $transition['offset'];
            }
        }

        $instants = [];

        // An offset tried twice gives the same instant, kept once by its timestamp.
        foreach ($offsets as $offset) {
            $instant = new DateTimeImmutable('@'.($wall - $offset))->setTimezone(new DateTimeZone('UTC'));

            if ($zone->getOffset($instant) === $offset) {
                $instants[$instant->getTimestamp()] = $instant;
            }
        }

        ksort($instants);

        return array_values($instants);
    }
}
