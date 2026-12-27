<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit;

use Phil\Heatmaps\Contribution;
use Phil\Heatmaps\ContributionRecorder;
use Phil\Heatmaps\DeviceClass;
use Phil\Heatmaps\ExcludedArea;
use Phil\Heatmaps\Grid\GridCell;
use Phil\Heatmaps\Period\HeatmapPeriod;
use Phil\Heatmaps\Point;
use Phil\Heatmaps\RecordOutcome;
use Phil\Heatmaps\ScrollBand;
use Phil\Heatmaps\Store\HeatmapKey;
use Phil\Heatmaps\Store\HeatmapStore;
use Phil\Heatmaps\Store\InMemoryHeatmapStore;
use Phil\Heatmaps\Tests\Support\Plans;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(ContributionRecorder::class)]
#[CoversClass(RecordOutcome::class)]
final class ContributionRecorderTest extends TestCase
{
    private InMemoryHeatmapStore $store;

    private ContributionRecorder $recorder;

    protected function setUp(): void
    {
        $this->store = new InMemoryHeatmapStore();
        $this->recorder = new ContributionRecorder($this->store, new MockClock('2026-11-30T23:30:00-05:00'));
    }

    private function key(string $route): HeatmapKey
    {
        return new HeatmapKey('shop', $route, DeviceClass::Mobile, HeatmapPeriod::fromString('2026-12'));
    }

    private function record(Contribution $contribution, bool $optedOut = false): RecordOutcome
    {
        return $this->recorder->record(
            'shop',
            Plans::plan(finestLevel: 2, excludedAreas: ['product' => [ExcludedArea::between(Point::of(0, 0.9), Point::of(1, 1))]]),
            $contribution,
            DeviceClass::Mobile,
            $optedOut,
        );
    }

    public function testAPageViewCountsOncePerCellAtEveryLevelInTheUtcPeriodOfItsDeclaredRoute(): void
    {
        $outcome = $this->record(new Contribution('/shop/tea?ref=mail', [Point::of(0.1, 0.1), Point::of(0.15, 0.15), Point::of(0.9, 0.1)], ScrollBand::at(12)));

        self::assertSame(RecordOutcome::Recorded, $outcome);
        self::assertSame([
            '0/0/0' => 1,
            '1/0/0' => 1,
            '2/0/0' => 1,
            '1/1/0' => 1,
            '2/3/0' => 1,
        ], $this->store->cellCounts($this->key('product')));
        self::assertSame([12 => 1], $this->store->scrollCounts($this->key('product')));
    }

    public function testTwoPageViewsAlikeCountTwice(): void
    {
        $this->record(new Contribution('/', [Point::of(0.1, 0.1)]));
        $this->record(new Contribution('/', [Point::of(0.1, 0.1)]));

        self::assertSame(['0/0/0' => 2, '1/0/0' => 2, '2/0/0' => 2], $this->store->cellCounts($this->key('home')));
    }

    public function testAClickInAnExcludedAreaIsDropped(): void
    {
        self::assertSame(RecordOutcome::NothingToRecord, $this->record(new Contribution('/shop/tea', [Point::of(0.5, 0.95)])));
        self::assertSame(RecordOutcome::Recorded, $this->record(new Contribution('/', [Point::of(0.5, 0.95)])));
        self::assertSame(['0/0/0' => 1, '1/1/1' => 1, '2/2/3' => 1], $this->store->cellCounts($this->key('home')));
        self::assertSame([], $this->store->cellCounts($this->key('product')));
    }

    public function testOnlyTheClicksInAnExcludedAreaAreDropped(): void
    {
        self::assertSame(RecordOutcome::Recorded, $this->record(new Contribution('/shop/tea', [Point::of(0.5, 0.95), Point::of(0.1, 0.1)])));
        self::assertSame(['0/0/0' => 1, '1/0/0' => 1, '2/0/0' => 1], $this->store->cellCounts($this->key('product')));
    }

    public function testTheStoreReceivesTheCellsAsAList(): void
    {
        $store = new class implements HeatmapStore {
            /** @var list<array<array-key, string>> */
            public array $added = [];

            public function add(HeatmapKey $key, array $cells, ?ScrollBand $scroll): void
            {
                $this->added[] = array_map(static fn (GridCell $cell): string => $cell->toString(), $cells);
            }

            public function cellCounts(HeatmapKey $key): array
            {
                return [];
            }

            public function scrollCounts(HeatmapKey $key): array
            {
                return [];
            }

            public function forgetBefore(string $site, HeatmapPeriod $period): void
            {
            }
        };

        new ContributionRecorder($store, new MockClock())->record('shop', Plans::plan(finestLevel: 1), new Contribution('/', [Point::of(0.9, 0.9)]), DeviceClass::Desktop, false);

        self::assertSame([[0 => '0/0/0', 1 => '1/1/1']], $store->added);
    }

    public function testADepthAloneIsRecorded(): void
    {
        self::assertSame(RecordOutcome::Recorded, $this->record(new Contribution('/', [], ScrollBand::at(0))));
        self::assertSame([], $this->store->cellCounts($this->key('home')));
        self::assertSame([0 => 1], $this->store->scrollCounts($this->key('home')));
    }

    public function testAContributionWithNeitherClickNorDepthRecordsNothing(): void
    {
        self::assertSame(RecordOutcome::NothingToRecord, $this->record(new Contribution('/')));
        self::assertSame([], $this->store->scrollCounts($this->key('home')));
    }

    public function testAPathUnderNoDeclaredRouteRecordsNothing(): void
    {
        self::assertSame(RecordOutcome::UndeclaredRoute, $this->record(new Contribution('/account/alice', [Point::of(0.5, 0.5)])));
        self::assertSame([], $this->store->cellCounts($this->key('(other)')));
    }

    public function testABrowserThatOptedOutRecordsNothing(): void
    {
        $contribution = new Contribution('/', [Point::of(0.5, 0.5)], ScrollBand::at(20));

        self::assertSame(RecordOutcome::OptedOut, $this->record($contribution, true));
        self::assertSame([], $this->store->cellCounts($this->key('home')));
        self::assertSame([], $this->store->scrollCounts($this->key('home')));
    }
}
