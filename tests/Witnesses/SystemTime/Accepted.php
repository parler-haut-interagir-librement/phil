<?php

declare(strict_types=1);

namespace Phil\Tests\Witnesses\SystemTime;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;
use Psr\Clock\ClockInterface;
use Symfony\Component\Clock\Clock;

/**
 * Each line reads a moment it is given, or a clock: none MUST be reported.
 *
 * @return list<mixed>
 */
function accepted(ClockInterface $clock): array
{
    return [
        $clock->now(),
        Clock::get()->now(),
        new DateTimeImmutable('2026-12-31 23:59:59', new DateTimeZone('UTC')),
        new DateTime('@0'),
        date('Y-m-d', 0),
        gmdate('Y-m-d', 0),
        strtotime('+1 day', 0),
        date_create_immutable('2026-12-31'),
        hrtime(true),
    ];
}
