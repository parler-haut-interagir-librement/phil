<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateInterval;
use DateTimeImmutable;
use Phil\TrustLevels\Exception\InvalidTrustLadder;

/**
 * A duration of the configuration, written in ISO 8601 (`P3D`, `P2W`, `PT12H`), from zero to ten years.
 */
final class Duration
{
    /** Ten years of 366 days, the longest duration a ladder holds. */
    public const int MAX_SECONDS = 316_224_000;

    private const string FORMAT = '/^P(?=\d|T\d)(\d{1,5}Y)?(\d{1,5}M)?(\d{1,5}W)?(\d{1,5}D)?(T(?=\d)(\d{1,6}H)?(\d{1,8}M)?(\d{1,9}S)?)?$/D';

    private function __construct()
    {
    }

    public static function of(string $duration): DateInterval
    {
        if (1 !== preg_match(self::FORMAT, $duration)) {
            throw InvalidTrustLadder::because(\sprintf('A duration is written in ISO 8601, as "P3D", "P2W" or "PT12H": "%s" is not.', mb_strimwidth(mb_scrub($duration, 'UTF-8'), 0, 40, '…', 'UTF-8')));
        }

        $interval = new DateInterval($duration);

        if (self::seconds($interval) > self::MAX_SECONDS) {
            throw InvalidTrustLadder::because(\sprintf('A duration is at most ten years: "%s" is longer.', $duration));
        }

        return $interval;
    }

    /**
     * How many seconds the duration adds to the Unix epoch, a stable measure to bound and compare durations.
     */
    public static function seconds(DateInterval $interval): int
    {
        return new DateTimeImmutable('@0')->add($interval)->getTimestamp();
    }
}
