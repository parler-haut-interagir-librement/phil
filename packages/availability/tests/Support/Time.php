<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Reservation\Interval;

/**
 * Spans given and read back as text, on the clock of Toronto unless another is named.
 */
final class Time
{
    private function __construct()
    {
    }

    public static function toronto(): DateTimeZone
    {
        return new DateTimeZone('America/Toronto');
    }

    public static function at(string $moment, ?DateTimeZone $zone = null): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, $zone ?? self::toronto());
    }

    public static function span(string $start, string $end, ?DateTimeZone $zone = null): Interval
    {
        return new Interval(self::at($start, $zone), self::at($end, $zone));
    }

    /**
     * @param list<Interval> $spans
     *
     * @return list<string>
     */
    public static function written(array $spans): array
    {
        return array_map(static fn (Interval $span): string => $span->start->format('Y-m-d H:i').' to '.$span->end->format('Y-m-d H:i'), $spans);
    }
}
