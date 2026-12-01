<?php

declare(strict_types=1);

namespace Phil\Tests\Witnesses\SystemTime;

use DateTime;
use DateTimeImmutable;
use DateTimeZone;

/**
 * Each line reads the time of the system: each one MUST be reported as `phil.systemTime`.
 *
 * @return list<mixed>
 */
function reads(): array
{
    return [
        new DateTimeImmutable(),
        new DateTime(),
        new DateTimeImmutable('now'),
        new DateTimeImmutable('NOW', new DateTimeZone('UTC')),
        new DateTime('now'),
        time(),
        microtime(true),
        date('Y-m-d'),
        gmdate('Y-m-d'),
        strtotime('+1 day'),
        date_create(),
        date_create_immutable(),
    ];
}
