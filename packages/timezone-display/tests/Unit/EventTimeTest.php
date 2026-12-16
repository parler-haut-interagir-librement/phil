<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay\Tests\Unit;

use DateTime;
use DateTimeZone;
use Phil\TimezoneDisplay\Attendance;
use Phil\TimezoneDisplay\EventTime;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EventTime::class)]
final class EventTimeTest extends TestCase
{
    public function testTheInstantIsKeptInUtcWithoutChangingIt(): void
    {
        $given = new DateTime('2026-12-11 19:00', new DateTimeZone('America/Toronto'));
        $event = new EventTime($given, new DateTimeZone('America/Toronto'), Attendance::InPerson);

        self::assertSame('2026-12-12T00:00:00+00:00', $event->instant->format('c'));
        self::assertSame('UTC', $event->instant->getTimezone()->getName());
        self::assertSame('America/Toronto', $given->getTimezone()->getName());
    }
}
