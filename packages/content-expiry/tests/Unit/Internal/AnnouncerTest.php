<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Internal;

use Phil\ContentExpiry\Internal\Announcer;
use Phil\ContentExpiry\Tests\Unit\Fixture\Announced;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Announcer::class)]
final class AnnouncerTest extends TestCase
{
    public function testAFailureIsToldWithoutALoggerToo(): void
    {
        $announced = new Announced();
        $announcer = new Announcer($announced, null);

        self::assertTrue($announcer->announce(new stdClass()));
        $announced->fails = true;
        self::assertFalse($announcer->announce(new stdClass()));
        self::assertCount(2, $announced->events);
    }
}
