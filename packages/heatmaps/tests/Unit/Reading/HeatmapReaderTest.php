<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit\Reading;

use Phil\Heatmaps\Contribution;
use Phil\Heatmaps\ContributionRecorder;
use Phil\Heatmaps\DeviceClass;
use Phil\Heatmaps\Period\HeatmapPeriod;
use Phil\Heatmaps\Point;
use Phil\Heatmaps\Reading\ClickHeatmap;
use Phil\Heatmaps\Reading\HeatmapReader;
use Phil\Heatmaps\Reading\ScrollHeatmap;
use Phil\Heatmaps\Reading\ScrollStep;
use Phil\Heatmaps\Reading\ShownCell;
use Phil\Heatmaps\ScrollBand;
use Phil\Heatmaps\Store\HeatmapKey;
use Phil\Heatmaps\Store\InMemoryHeatmapStore;
use Phil\Heatmaps\Tests\Support\Plans;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(HeatmapReader::class)]
#[CoversClass(ClickHeatmap::class)]
#[CoversClass(ShownCell::class)]
#[CoversClass(ScrollHeatmap::class)]
#[CoversClass(ScrollStep::class)]
final class HeatmapReaderTest extends TestCase
{
    private InMemoryHeatmapStore $store;

    protected function setUp(): void
    {
        $this->store = new InMemoryHeatmapStore();
    }

    private function key(): HeatmapKey
    {
        return new HeatmapKey('shop', 'home', DeviceClass::Desktop, HeatmapPeriod::fromString('2026-12'));
    }

    /**
     * @param list<array{float, float}> $clicks
     */
    private function pageViews(int $count, array $clicks, int $finestLevel = 2): void
    {
        $recorder = new ContributionRecorder($this->store, new MockClock('2026-12-10T12:00:00Z'));
        $points = array_map(static fn (array $click): Point => Point::of(...$click), $clicks);

        for ($view = 0; $view < $count; ++$view) {
            $recorder->record('shop', Plans::plan(finestLevel: $finestLevel), new Contribution('/', $points), DeviceClass::Desktop, false);
        }
    }

    private function scrolls(int $count, int $band): void
    {
        for ($view = 0; $view < $count; ++$view) {
            $this->store->add($this->key(), [], ScrollBand::at($band));
        }
    }

    /**
     * @return array<string, int>
     */
    private function clicks(int $finestLevel = 2, int $threshold = 3): array
    {
        $map = new HeatmapReader($this->store)->clicks($this->key(), Plans::plan($threshold, $finestLevel));
        $shown = [];

        foreach ($map->cells as $cell) {
            $shown[$cell->cell->toString()] = $cell->pageViews;
        }

        return $shown;
    }

    /**
     * @return array<int, int>
     */
    private function steps(int $threshold = 3): array
    {
        $map = new HeatmapReader($this->store)->scroll($this->key(), Plans::plan($threshold));
        $steps = [];

        foreach ($map->steps as $step) {
            $steps[$step->percent] = $step->pageViews;
        }

        return $steps;
    }

    public function testAMapUnderTheThresholdIsWithheld(): void
    {
        $this->pageViews(2, [[0.1, 0.1]]);

        $map = new HeatmapReader($this->store)->clicks($this->key(), Plans::plan(3));

        self::assertTrue($map->isWithheld());
        self::assertNull($map->pageViews);
        self::assertSame([], $map->cells);
        self::assertSame(0, $map->busiest());
    }

    public function testACellEnoughPageViewsReachIsShownAtTheFinestLevel(): void
    {
        $this->pageViews(3, [[0.1, 0.1]]);

        $map = new HeatmapReader($this->store)->clicks($this->key(), Plans::plan(3));

        self::assertFalse($map->isWithheld());
        self::assertSame(3, $map->pageViews);
        self::assertSame(['2/0/0' => 3], $this->clicks());
        self::assertSame(3, $map->busiest());
    }

    public function testACellIsShownWholeWhenOneOfItsChildrenIsUnderTheThreshold(): void
    {
        $this->pageViews(3, [[0.1, 0.1]]);
        $this->pageViews(1, [[0.9, 0.9]]);

        self::assertSame(['0/0/0' => 4], $this->clicks());
    }

    public function testEachBranchSplitsAsFarAsItsCountsAllow(): void
    {
        $this->pageViews(3, [[0.1, 0.1]]);
        $this->pageViews(3, [[0.4, 0.1]]);
        $this->pageViews(4, [[0.9, 0.9]]);
        $this->pageViews(1, [[0.6, 0.9]]);

        self::assertSame(['2/0/0' => 3, '2/1/0' => 3, '1/1/1' => 5], $this->clicks());
    }

    public function testAPageViewReachingTwoCellsCountsInEach(): void
    {
        $this->pageViews(3, [[0.1, 0.1], [0.9, 0.9]]);

        self::assertSame(['2/0/0' => 3, '2/3/3' => 3], $this->clicks());
    }

    public function testAMapIsReadNoFinerThanThePlanSays(): void
    {
        $this->pageViews(3, [[0.1, 0.1]]);

        self::assertSame(['1/0/0' => 3], $this->clicks(finestLevel: 1));
    }

    public function testACellWhoseChildrenWereNeverCountedIsShownWhole(): void
    {
        $this->pageViews(3, [[0.1, 0.1]]);

        self::assertSame(['2/0/0' => 3], $this->clicks(finestLevel: 3));
    }

    public function testTheCellsShowTheirOwnCount(): void
    {
        $this->pageViews(5, [[0.1, 0.1]]);
        $this->pageViews(3, [[0.9, 0.1]]);

        self::assertSame(['2/0/0' => 5, '2/3/0' => 3], $this->clicks());
    }

    public function testAScrollMapUnderTheThresholdIsWithheld(): void
    {
        $this->scrolls(2, 20);

        $map = new HeatmapReader($this->store)->scroll($this->key(), Plans::plan(3));

        self::assertTrue($map->isWithheld());
        self::assertNull($map->pageViews);
        self::assertSame([], $map->steps);
    }

    public function testTheStepsSayHowManyReadAtLeastThatFar(): void
    {
        $this->scrolls(3, 20);
        $this->scrolls(3, 10);
        $this->scrolls(4, 0);

        $map = new HeatmapReader($this->store)->scroll($this->key(), Plans::plan(3));

        self::assertFalse($map->isWithheld());
        self::assertSame(10, $map->pageViews);
        self::assertCount(3, $map->steps);
        self::assertSame([0 => 10, 50 => 6, 100 => 3], $this->steps());
    }

    public function testBandsAreGroupedUntilTheyMeetTheThreshold(): void
    {
        $this->scrolls(1, 20);
        $this->scrolls(1, 19);
        $this->scrolls(1, 18);
        $this->scrolls(2, 10);
        $this->scrolls(1, 9);
        $this->scrolls(3, 2);

        self::assertSame([0 => 9, 10 => 9, 45 => 6, 90 => 3], $this->steps());
    }

    public function testThePageViewsThatStoppedAtTheTopCloseTheTopGroup(): void
    {
        $this->scrolls(3, 20);
        $this->scrolls(1, 1);
        $this->scrolls(2, 0);

        self::assertSame([0 => 6, 100 => 3], $this->steps());
    }

    public function testATopGroupUnderTheThresholdJoinsTheOneUnderIt(): void
    {
        $this->scrolls(3, 20);
        $this->scrolls(3, 10);
        $this->scrolls(1, 5);

        self::assertSame([0 => 7, 100 => 3], $this->steps());
    }

    public function testASingleGroupIsShownFromTheTop(): void
    {
        $this->scrolls(3, 20);
        $this->scrolls(1, 5);

        self::assertSame([0 => 4], $this->steps());
    }

    public function testTheTopStepIsAddedWhenNobodyStoppedAboveTheLastGroup(): void
    {
        $this->scrolls(3, 20);
        $this->scrolls(3, 10);

        self::assertSame([0 => 6, 50 => 6, 100 => 3], $this->steps());
    }
}
