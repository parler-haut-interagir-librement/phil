<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Phil\ReportingBundle\Domain\Format\MetricFormat;
use Phil\ReportingBundle\Domain\ValueObject\Metric;
use Phil\ReportingBundle\Domain\ValueObject\Period;
use Phil\ReportingBundle\Domain\ValueObject\Series;
use Phil\ReportingBundle\Domain\ValueObject\SeriesSet;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Measure;
use Phil\SearchConsoleBundle\Domain\ValueObject\DayFigures;
use Phil\SearchConsoleBundle\Infrastructure\Memory\InMemoryFigureStore;
use Phil\SearchConsoleBundle\Infrastructure\Reporting\SearchConsoleDays;
use Phil\SearchConsoleBundle\Infrastructure\Reporting\SearchConsoleMetric;
use Phil\SearchConsoleBundle\Infrastructure\Reporting\SearchConsoleSeries;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SearchConsoleMetric::class)]
#[CoversClass(SearchConsoleSeries::class)]
#[CoversClass(SearchConsoleDays::class)]
final class WidgetsTest extends TestCase
{
    private InMemoryFigureStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryFigureStore();
        $this->store->replaceDay('site', SearchType::Web, new DayFigures('2026-12-01', 9, 90, 0.1, 1.0), []);
        $this->store->replaceDay('site', SearchType::Web, new DayFigures('2026-12-02', 1, 10, 0.1, 2.0), []);
        $this->store->replaceDay('site', SearchType::Web, new DayFigures('2026-12-04', 3, 30, 0.1, 6.0, true), []);
        $this->store->replaceDay('site', SearchType::Image, new DayFigures('2026-12-03', 50, 500, 0.1, 1.0), []);
    }

    public function testThePeriodCoversTheDatesOfItsStartAndOfItsLastSecond(): void
    {
        $range = SearchConsoleDays::of($this->period('2026-12-02 00:00 America/Toronto', '2026-12-05 00:00 America/Toronto'));

        self::assertSame(['2026-12-02', '2026-12-04'], [$range->start, $range->end]);

        $range = SearchConsoleDays::of($this->period('2026-12-02 23:30 UTC', '2026-12-05 00:00:01 UTC'));

        self::assertSame(['2026-12-02', '2026-12-05'], [$range->start, $range->end]);
    }

    public function testTheMetrics(): void
    {
        $period = $this->period('2026-12-02 00:00 America/Los_Angeles', '2026-12-05 00:00 America/Los_Angeles');

        self::assertEquals(new Metric(4.0), $this->metric(Measure::Clicks)->metric($period));
        self::assertEquals(new Metric(40.0), $this->metric(Measure::Impressions)->metric($period));
        self::assertEquals(new Metric(0.1, MetricFormat::Percent, decimals: 1), $this->metric(Measure::Ctr)->metric($period));
        self::assertEquals(new Metric(5.0, decimals: 1), $this->metric(Measure::Position)->metric($period));
        self::assertEquals(new Metric(50.0), new SearchConsoleMetric($this->store, 'site', SearchType::Image, Measure::Clicks)->metric($period));
        self::assertSame('Average position', $this->metric(Measure::Position)->title());
        self::assertSame('search_console', SearchConsoleMetric::key());
    }

    public function testTheSeriesDayByDay(): void
    {
        $series = new SearchConsoleSeries($this->store, 'site', SearchType::Web);
        $set = $series->series($this->period('2026-12-02 00:00 America/Los_Angeles', '2026-12-05 00:00 America/Los_Angeles'));

        self::assertEquals(new SeriesSet(['2026-12-02', '2026-12-03', '2026-12-04'], [new Series('Clicks', [1.0, null, 3.0]), new Series('Impressions', [10.0, null, 30.0])]), $set);
        self::assertSame([1.0, null, 3.0], $set->series[0]->values);
        self::assertSame([10.0, null, 30.0], $set->series[1]->values);
        self::assertSame('Search Console', $series->title());
        self::assertSame('search_console', SearchConsoleSeries::key());
    }

    public function testALongPeriodShowsItsLatestDays(): void
    {
        $set = new SearchConsoleSeries($this->store, 'site', SearchType::Web)->series($this->period('2025-01-01 00:00 America/Los_Angeles', '2026-12-05 00:00 America/Los_Angeles'));

        self::assertCount(SeriesSet::MAX_LABELS, $set->labels);
        self::assertSame('2026-12-04', $set->labels[SeriesSet::MAX_LABELS - 1]);
        self::assertSame('2025-07-23', $set->labels[0]);
        self::assertSame(9.0, $set->series[0]->values[SeriesSet::MAX_LABELS - 4]);
    }

    public function testAPeriodOfOneDay(): void
    {
        $set = new SearchConsoleSeries($this->store, 'site', SearchType::Web)->series($this->period('2026-12-01 00:00 America/Los_Angeles', '2026-12-02 00:00 America/Los_Angeles'));

        self::assertSame(['2026-12-01'], $set->labels);
        self::assertSame([9.0], $set->series[0]->values);
    }

    private function metric(Measure $measure): SearchConsoleMetric
    {
        return new SearchConsoleMetric($this->store, 'site', SearchType::Web, $measure);
    }

    private function period(string $start, string $end): Period
    {
        return new Period(new DateTimeImmutable($start), new DateTimeImmutable($end));
    }

    public function testThePeriodEndsOnItsLastDayWhereTheClocksChangeAtMidnight(): void
    {
        self::assertSame('2026-03-07', SearchConsoleDays::of($this->period('2026-03-01 America/Havana', '2026-03-08 America/Havana'))->end);
    }
}
