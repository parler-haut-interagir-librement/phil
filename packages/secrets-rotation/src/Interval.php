<?php

declare(strict_types=1);

namespace Phil\SecretsRotation;

use DateInterval;
use DateTimeImmutable;
use Phil\SecretsRotation\Exception\InvalidConfiguration;

/**
 * The checks of a duration.
 *
 * @internal
 */
final class Interval
{
    public static function checkNotNegative(DateInterval $interval, string $what): void
    {
        $origin = new DateTimeImmutable('@0');

        if ($origin->add($interval) < $origin) {
            throw InvalidConfiguration::because($what.' is not negative');
        }
    }

    public static function checkPositive(DateInterval $interval, string $what): void
    {
        $origin = new DateTimeImmutable('@0');

        if ($origin->add($interval) <= $origin) {
            throw InvalidConfiguration::because($what.' is longer than zero');
        }
    }
}
