<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateInterval;
use DateTimeImmutable;

/**
 * Durations compared as they fall from one fixed instant, the same for every policy: a month and thirty days compare
 * the same way on every run.
 *
 * @internal
 */
final class Durations
{
    private const string ORIGIN = '2001-01-01T00:00:00+00:00';

    public static function compare(DateInterval $a, DateInterval $b): int
    {
        $origin = new DateTimeImmutable(self::ORIGIN);

        return $origin->add($a) <=> $origin->add($b);
    }

    public static function isPositive(DateInterval $interval): bool
    {
        return self::compare($interval, new DateInterval('PT0S')) > 0;
    }
}
