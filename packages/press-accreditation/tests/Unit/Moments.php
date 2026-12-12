<?php

declare(strict_types=1);

namespace Phil\PressAccreditation\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Moments in Montréal, written as the tests read them.
 */
final class Moments
{
    public static function at(string $moment): DateTimeImmutable
    {
        return new DateTimeImmutable($moment, new DateTimeZone('America/Toronto'));
    }
}
