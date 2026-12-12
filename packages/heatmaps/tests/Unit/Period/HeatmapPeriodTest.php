<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit\Period;

use DateTimeImmutable;
use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\Period\HeatmapPeriod;
use Phil\Heatmaps\Period\PeriodGranularity;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HeatmapPeriod::class)]
#[CoversClass(PeriodGranularity::class)]
#[CoversClass(InvalidHeatmapValue::class)]
final class HeatmapPeriodTest extends TestCase
{
    public function testThePeriodOfAnInstantIsTakenInUtc(): void
    {
        $evening = new DateTimeImmutable('2026-12-31T20:00:00-05:00');

        $month = HeatmapPeriod::of($evening, PeriodGranularity::Month);
        self::assertSame('2027-01', $month->value);
        self::assertSame(PeriodGranularity::Month, $month->granularity);
        self::assertSame('2027-01-01T00:00:00+00:00', $month->start()->format(\DATE_ATOM));

        $week = HeatmapPeriod::of($evening, PeriodGranularity::IsoWeek);
        self::assertSame('2026-W53', $week->value);
        self::assertSame(PeriodGranularity::IsoWeek, $week->granularity);
        self::assertSame('2026-12-28T00:00:00+00:00', $week->start()->format(\DATE_ATOM));
    }

    public function testAnIsoWeekBelongsToTheYearOfItsThursday(): void
    {
        self::assertSame('2026-W01', HeatmapPeriod::of(new DateTimeImmutable('2025-12-29T12:00:00Z'), PeriodGranularity::IsoWeek)->toString());
    }

    public function testAPeriodIsReadBackFromItsString(): void
    {
        $week = HeatmapPeriod::fromString('2026-W50');
        self::assertSame(PeriodGranularity::IsoWeek, $week->granularity);
        self::assertSame('2026-12-07T00:00:00+00:00', $week->start()->format(\DATE_ATOM));

        $month = HeatmapPeriod::fromString('2026-02');
        self::assertSame(PeriodGranularity::Month, $month->granularity);
        self::assertSame('2026-02-01T00:00:00+00:00', $month->start()->format(\DATE_ATOM));
        self::assertSame('2026-02', (string) $month);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notPeriods(): iterable
    {
        yield 'a day' => ['2026-12-10'];
        yield 'short year' => ['26-12'];
        yield 'one-digit month' => ['2026-1'];
        yield 'lower-case week' => ['2026-w50'];
        yield 'trailing new line' => ["2026-12\n"];
        yield 'leading text' => ['x2026-12'];
        yield 'week with leading text' => ['x2026-W50'];
        yield 'week with trailing text' => ['2026-W50x'];
        yield 'week with a trailing new line' => ["2026-W50\n"];
    }

    #[DataProvider('notPeriods')]
    public function testAStringThatIsNoPeriodIsRefused(string $value): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because(\sprintf('"%s" is neither an ISO week (YYYY-Www) nor a month (YYYY-MM).', $value)));

        HeatmapPeriod::fromString($value);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function outsideTheCalendar(): iterable
    {
        yield 'month 13' => ['2026-13'];
        yield 'month 0' => ['2026-00'];
        yield 'week 0' => ['2026-W00'];
        yield 'week 53 of a 52-week year' => ['2025-W53'];
    }

    #[DataProvider('outsideTheCalendar')]
    public function testAPeriodOutsideTheCalendarIsRefused(string $value): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because(\sprintf('"%s" is not a week or a month of the calendar.', $value)));

        HeatmapPeriod::fromString($value);
    }

    public function testPeriodsCompareByTheirStart(): void
    {
        $november = HeatmapPeriod::fromString('2026-11');
        $december = HeatmapPeriod::fromString('2026-12');

        self::assertTrue($november->isBefore($december));
        self::assertFalse($december->isBefore($november));
        self::assertFalse($december->isBefore(HeatmapPeriod::fromString('2026-12')));
        self::assertTrue($december->equals(HeatmapPeriod::fromString('2026-12')));
        self::assertFalse($december->equals($november));
    }
}
