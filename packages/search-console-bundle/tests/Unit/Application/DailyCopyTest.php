<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Tests\Unit\Application;

use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Exception\RequestFailed;
use Phil\SearchConsole\Property;
use Phil\SearchConsole\Row;
use Phil\SearchConsole\SearchConsoleClient;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Application\CopyReport;
use Phil\SearchConsoleBundle\Application\DailyCopy;
use Phil\SearchConsoleBundle\Application\Properties;
use Phil\SearchConsoleBundle\Application\TypeCopy;
use Phil\SearchConsoleBundle\Domain\Exception\UnknownProperty;
use Phil\SearchConsoleBundle\Domain\ValueObject\DayFigures;
use Phil\SearchConsoleBundle\Domain\ValueObject\PropertySettings;
use Phil\SearchConsoleBundle\Infrastructure\Memory\InMemoryFigureStore;
use Phil\SearchConsoleBundle\Tests\Unit\Fixture\FakeGoogle;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\DependencyInjection\ServiceLocator;

#[CoversClass(DailyCopy::class)]
#[CoversClass(CopyReport::class)]
#[CoversClass(TypeCopy::class)]
#[CoversClass(Properties::class)]
final class DailyCopyTest extends TestCase
{
    private FakeGoogle $google;

    private InMemoryFigureStore $store;

    private MockClock $clock;

    protected function setUp(): void
    {
        $this->google = new FakeGoogle();
        $this->store = new InMemoryFigureStore();
        // 4 a.m. on the Pacific coast: yesterday is the 4th.
        $this->clock = new MockClock('2026-12-05 12:00:00 UTC');
    }

    public function testTheFirstCopyReadsTheInitialDaysAndKeepsTheLatestProvisional(): void
    {
        $this->google
            ->page([[['2026-12-02'], 10, 100], [['2026-12-04'], 5, 50]], ['firstIncompleteDate' => '2026-12-04'])
            ->page([[['2026-12-02', 'cats', 'https://example.com/'], 3, 30], [['2026-12-04', 'dogs', 'https://example.com/a'], 1, 5]], ['firstIncompleteDate' => '2026-12-04']);

        $report = $this->copy()->copy('site');

        self::assertSame('site', $report->property);
        self::assertCount(1, $report->types);
        self::assertSame(3, $report->days());
        self::assertSame(2, $report->rows());
        $copy = $report->types[0];
        self::assertSame(SearchType::Web, $copy->type);
        self::assertSame(['2026-12-02', '2026-12-04'], [$copy->range?->start, $copy->range?->end]);
        self::assertSame([3, 2, '2026-12-03', false], [$copy->days, $copy->rows, $copy->lastFinalDay, $copy->truncated]);

        self::assertCount(2, $this->google->requests);
        self::assertSame('POST', $this->google->requests[0]['method']);
        self::assertSame('https://www.googleapis.com/webmasters/v3/sites/sc-domain%3Aexample.com/searchAnalytics/query', $this->google->requests[0]['url']);
        self::assertSame(['2026-12-02', '2026-12-04', ['date'], 'web', 'all', 25_000, 0], $this->query(0));
        self::assertSame(['2026-12-02', '2026-12-04', ['date', 'query', 'page'], 'web', 'all', 25_000, 0], $this->query(1));

        $days = $this->store->days('site', SearchType::Web, DateRange::of('2026-12-01', '2026-12-05'));
        self::assertEquals([
            new DayFigures('2026-12-02', 10, 100, 0.1, 4.5),
            new DayFigures('2026-12-03', 0, 0, 0.0, 0.0),
            new DayFigures('2026-12-04', 5, 50, 0.1, 4.5, true),
        ], $days);
        self::assertSame('2026-12-03', $this->store->lastFinalDay('site', SearchType::Web));
        self::assertSame([['date' => '2026-12-02', 'query' => 'cats', 'page' => 'https://example.com/']], array_map(static fn (Row $row): array => $row->keys, $this->store->rows('site', SearchType::Web, '2026-12-02')));
        self::assertSame([], $this->store->rows('site', SearchType::Web, '2026-12-03'));
        self::assertTrue($this->store->rows('site', SearchType::Web, '2026-12-04')[0]->provisional);
    }

    public function testTheNextCopyStartsAfterTheLatestFinalDayAndReplacesTheProvisionalOnes(): void
    {
        $this->store->replaceDay('site', SearchType::Web, new DayFigures('2026-12-03', 1, 10, 0.1, 3.0), []);
        $this->store->replaceDay('site', SearchType::Web, new DayFigures('2026-12-04', 2, 20, 0.1, 3.0, true), [new Row(['date' => '2026-12-04', 'query' => 'old', 'page' => 'https://example.com/'], 2, 20, 0.1, 3.0, true)]);

        $this->clock->modify('+1 day');
        $this->google
            ->page([[['2026-12-04'], 7, 70], [['2026-12-05'], 8, 80]])
            ->page([[['2026-12-04', 'new', 'https://example.com/'], 7, 70]]);

        $copy = $this->copy()->copy('site')->types[0];

        self::assertSame(['2026-12-04', '2026-12-05'], [$copy->range?->start, $copy->range?->end]);
        self::assertSame([2, 1, '2026-12-05'], [$copy->days, $copy->rows, $copy->lastFinalDay]);
        self::assertEquals(new DayFigures('2026-12-04', 7, 70, 0.1, 4.5), $this->store->days('site', SearchType::Web, DateRange::day('2026-12-04'))[0]);
        self::assertSame(['new'], array_map(static fn (Row $row): ?string => $row->key(Dimension::Query), $this->store->rows('site', SearchType::Web, '2026-12-04')));
        self::assertSame('2026-12-05', $this->store->lastFinalDay('site', SearchType::Web));
    }

    public function testAPropertyUpToDateAsksNothing(): void
    {
        $this->store->replaceDay('site', SearchType::Web, new DayFigures('2026-12-04', 1, 10, 0.1, 3.0), []);

        $copy = $this->copy()->copy('site')->types[0];

        self::assertSame([], $this->google->requests);
        self::assertEquals(new TypeCopy(SearchType::Web, null, 0, 0, '2026-12-04', false), $copy);
        self::assertFalse($copy->truncated);
    }

    public function testTheLastDayAloneIsReadWhenTheDayBeforeIsFinal(): void
    {
        $this->store->replaceDay('site', SearchType::Web, new DayFigures('2026-12-03', 1, 10, 0.1, 3.0), []);
        $this->google->page([[['2026-12-04'], 2, 20]])->page([]);

        $copy = $this->copy()->copy('site')->types[0];

        self::assertSame(['2026-12-04', '2026-12-04'], [$copy->range?->start, $copy->range?->end]);
        self::assertSame([1, '2026-12-04'], [$copy->days, $copy->lastFinalDay]);
    }

    public function testTheFirstIncompleteDateWinsOverTheHour(): void
    {
        $this->google->page([], ['firstIncompleteDate' => '2026-12-04', 'firstIncompleteHour' => '2026-12-02T12:00:00Z'])->page([]);

        self::assertSame('2026-12-03', $this->copy()->copy('site')->types[0]->lastFinalDay);
    }

    public function testACopyLongStoppedReadsTheInitialDaysOnly(): void
    {
        $this->store->replaceDay('site', SearchType::Web, new DayFigures('2026-01-04', 1, 10, 0.1, 3.0), []);
        $this->google->page([])->page([]);

        $copy = $this->copy()->copy('site')->types[0];

        self::assertSame(['2026-12-02', '2026-12-04'], [$copy->range?->start, $copy->range?->end]);
        self::assertSame('2026-12-04', $copy->lastFinalDay);
    }

    public function testTheLatestFinalDayIsKeptWhenEveryDayReadIsProvisional(): void
    {
        $this->store->replaceDay('site', SearchType::Web, new DayFigures('2026-12-02', 1, 10, 0.1, 3.0), []);
        $this->google->page([], ['firstIncompleteDate' => '2026-12-03'])->page([]);

        $copy = $this->copy()->copy('site')->types[0];

        self::assertSame('2026-12-02', $copy->lastFinalDay);
        self::assertSame('2026-12-02', $this->store->lastFinalDay('site', SearchType::Web));
    }

    public function testTheDetailedRowsAreCutAtTheLimit(): void
    {
        $this->google
            ->page([[['2026-12-04'], 3, 30]])
            ->page([[['2026-12-04', 'a', 'https://example.com/'], 2, 20], [['2026-12-04', 'b', 'https://example.com/'], 1, 10]]);

        $copy = $this->copy(maxRows: 2)->copy('site')->types[0];

        self::assertCount(2, $this->google->requests);
        self::assertSame(2, $this->query(1)[5]);
        self::assertSame([2, true], [$copy->rows, $copy->truncated]);
    }

    public function testRowsBelowTheLimitAreNotCut(): void
    {
        $this->google
            ->page([[['2026-12-04'], 3, 30]])
            ->page([[['2026-12-04', 'a', 'https://example.com/'], 2, 20], [['2026-12-04', 'b', 'https://example.com/'], 1, 10]]);

        $copy = $this->copy(maxRows: 3)->copy('site')->types[0];

        self::assertSame(3, $this->query(1)[5]);
        self::assertSame([2, false], [$copy->rows, $copy->truncated]);
    }

    public function testWithoutDimensionsOnlyTheTotalsAreRead(): void
    {
        $this->google->page([[['2026-12-04'], 3, 30]]);

        $copy = $this->copy(dimensions: [])->copy('site')->types[0];

        self::assertCount(1, $this->google->requests);
        self::assertSame([3, 0], [$copy->days, $copy->rows]);
    }

    public function testTheFirstIncompleteHourMarksItsPacificDay(): void
    {
        // 3 a.m. in UTC on the 5th is 7 p.m. on the 4th on the Pacific coast.
        $this->google->page([], ['firstIncompleteHour' => '2026-12-05T03:00:00Z'])->page([]);

        $copy = $this->copy()->copy('site')->types[0];

        self::assertSame('2026-12-03', $copy->lastFinalDay);
        self::assertTrue($this->store->days('site', SearchType::Web, DateRange::day('2026-12-04'))[0]->provisional);
    }

    public function testEachTypeOfSearchIsCopiedOnItsOwn(): void
    {
        $this->google->page([[['2026-12-04'], 1, 10]])->page([[['2026-12-04'], 2, 20]]);

        $report = $this->copy(types: [SearchType::Web, SearchType::Image], dimensions: [])->copy('site');

        self::assertSame([SearchType::Web, SearchType::Image], array_map(static fn (TypeCopy $copy): SearchType => $copy->type, $report->types));
        self::assertSame('image', $this->google->requests[1]['body']['type']);
        self::assertSame(1, $this->store->days('site', SearchType::Web, DateRange::day('2026-12-04'))[0]->clicks);
        self::assertSame(2, $this->store->days('site', SearchType::Image, DateRange::day('2026-12-04'))[0]->clicks);
        self::assertSame(6, $report->days());
    }

    public function testTheClientOfAnUnknownPropertyIsRefused(): void
    {
        $properties = new Properties([], new ServiceLocator(['site' => static fn (): stdClass => new stdClass()]));

        $this->expectException(UnknownProperty::class);

        $properties->client('site');
    }

    public function testAnUnknownPropertyIsRefused(): void
    {
        $this->expectException(UnknownProperty::class);
        $this->expectExceptionMessageIsOrContains('No Search Console property is configured under the name "elsewhere".');

        $this->copy()->copy('elsewhere');
    }

    public function testARefusalOfGoogleStopsTheCopyWithoutWritingTheDay(): void
    {
        $this->google->answer(FakeGoogle::json(['error' => ['code' => 403, 'status' => 'PERMISSION_DENIED', 'message' => 'No access.']], 403));

        try {
            $this->copy()->copy('site');
            self::fail('The refusal went unnoticed.');
        } catch (RequestFailed $requestFailed) {
            self::assertSame(403, $requestFailed->status);
        }

        self::assertNull($this->store->lastFinalDay('site', SearchType::Web));
    }

    /**
     * @param list<SearchType> $types
     * @param list<Dimension>  $dimensions
     */
    private function copy(array $types = [SearchType::Web], array $dimensions = [Dimension::Query, Dimension::Page], int $maxRows = 50_000): DailyCopy
    {
        $settings = new PropertySettings('site', Property::of('sc-domain:example.com'), $types, $dimensions, 3, $maxRows);
        $client = $this->google->client();

        return new DailyCopy(new Properties([$settings], new ServiceLocator(['site' => static fn (): SearchConsoleClient => $client])), $this->store, $this->clock);
    }

    /**
     * @return list<mixed>
     */
    private function query(int $request): array
    {
        $body = $this->google->requests[$request]['body'];

        return [$body['startDate'], $body['endDate'], $body['dimensions'], $body['type'], $body['dataState'], $body['rowLimit'], $body['startRow']];
    }
}
