<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\SeriesBundle\Domain\Calendar;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Calendar::class)]
final class CalendarTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, int, string}>
     */
    public static function durations(): iterable
    {
        yield 'none' => ['2026-01-31 12:00', 'P1M', 0, '2026-01-31 12:00:00'];
        yield 'months' => ['2026-01-31 12:00', 'P1M', 2, '2026-03-31 12:00:00'];
        yield 'one month' => ['2026-01-31 12:00', 'P1M', 1, '2026-03-03 12:00:00'];
        yield 'years' => ['2024-02-29 00:00', 'P1Y', 1, '2025-03-01 00:00:00'];
        yield 'weeks and days' => ['2026-12-01 00:00', 'P1W2D', 3, '2026-12-28 00:00:00'];
        yield 'hours, minutes and seconds' => ['2026-12-01 00:00', 'PT1H2M3S', 2, '2026-12-01 02:04:06'];
    }

    #[DataProvider('durations')]
    public function testADurationIsAddedAsManyTimesAsGiven(string $from, string $duration, int $times, string $expected): void
    {
        self::assertSame($expected, Calendar::add(new DateTimeImmutable($from.' UTC'), $duration, $times)->format('Y-m-d H:i:s'));
    }

    public function testADayIsADayOnTheClockOfItsZone(): void
    {
        $zone = new DateTimeZone('America/Toronto');

        self::assertSame('2026-03-09 09:00 -04:00', Calendar::add(new DateTimeImmutable('2026-03-07 09:00', $zone), 'P1D', 2)->format('Y-m-d H:i P'));
    }
}
