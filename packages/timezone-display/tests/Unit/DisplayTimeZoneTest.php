<?php

declare(strict_types=1);

namespace Phil\TimezoneDisplay\Tests\Unit;

use DateTimeZone;
use Phil\TimezoneDisplay\DisplayTimeZone;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DisplayTimeZone::class)]
final class DisplayTimeZoneTest extends TestCase
{
    public function testTheAccountComesFirstThenTheEventThenTheSite(): void
    {
        $zones = new DisplayTimeZone(new DateTimeZone('America/Toronto'));
        $account = new DateTimeZone('Europe/Paris');
        $event = new DateTimeZone('Asia/Kolkata');

        self::assertSame($account, $zones->resolve($account, $event));
        self::assertSame($event, $zones->resolve(null, $event));
        self::assertSame('America/Toronto', $zones->resolve(null)->getName());
    }
}
