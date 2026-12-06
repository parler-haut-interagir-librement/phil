<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Domain;

use DateInterval;
use DateTimeImmutable;

/**
 * Durations added to a date on the calendar: P1M is one month, whatever its days, and P1D one day, whatever a change
 * of clocks makes of it in the date's time zone.
 */
final class Calendar
{
    private function __construct()
    {
    }

    /**
     * The date, plus the duration as many times as given: each part of the duration is multiplied, then added once.
     */
    public static function add(DateTimeImmutable $date, string $duration, int $times): DateTimeImmutable
    {
        $once = new DateInterval($duration);
        $interval = new DateInterval('PT0S');
        $interval->y = $once->y * $times;
        $interval->m = $once->m * $times;
        $interval->d = $once->d * $times;
        $interval->h = $once->h * $times;
        $interval->i = $once->i * $times;
        $interval->s = $once->s * $times;

        return $date->add($interval);
    }
}
