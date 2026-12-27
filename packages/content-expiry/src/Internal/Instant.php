<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Internal;

use DateInterval;
use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Instants in UTC, to the second: what the stores and the scheduler keep.
 *
 * @internal
 */
final class Instant
{
    private function __construct()
    {
    }

    public static function of(DateTimeInterface $moment): DateTimeImmutable
    {
        return new DateTimeImmutable('@'.$moment->getTimestamp())->setTimezone(new DateTimeZone('UTC'));
    }

    public static function plusDays(DateTimeInterface $moment, int $days): DateTimeImmutable
    {
        return self::of($moment)->add(new DateInterval(\sprintf('PT%dH', 24 * $days)));
    }

    public static function minusDays(DateTimeInterface $moment, int $days): DateTimeImmutable
    {
        return self::of($moment)->sub(new DateInterval(\sprintf('PT%dH', 24 * $days)));
    }
}
