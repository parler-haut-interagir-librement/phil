<?php

declare(strict_types=1);

namespace Phil\ContentExpiry\Tests\Unit\Internal;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ContentExpiry\Internal\Instant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Instant::class)]
final class InstantTest extends TestCase
{
    public function testAnInstantIsInUtcToTheSecond(): void
    {
        $moment = new DateTimeImmutable('2027-03-14 01:30:00.750', new DateTimeZone('America/Toronto'));

        self::assertSame('2027-03-14 06:30:00.000 UTC', Instant::of($moment)->format('Y-m-d H:i:s.v e'));
        // The night the clocks change: a day is 24 hours.
        self::assertSame('2027-03-15 06:30:00.000 UTC', Instant::plusDays($moment, 1)->format('Y-m-d H:i:s.v e'));
        self::assertSame('2027-04-13 06:30:00', Instant::plusDays($moment, 30)->format('Y-m-d H:i:s'));
    }
}
