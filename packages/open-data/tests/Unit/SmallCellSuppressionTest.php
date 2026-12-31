<?php

declare(strict_types=1);

namespace Phil\OpenData\Tests\Unit;

use Phil\OpenData\EarlierCounts;
use Phil\OpenData\Exception\PublicationRefused;
use Phil\OpenData\SmallCellSuppression;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SmallCellSuppression::class)]
#[CoversClass(EarlierCounts::class)]
final class SmallCellSuppressionTest extends TestCase
{
    public function testItSuppressesTheCountsUnderTheThresholdButNotZero(): void
    {
        // No two rows share a dimension: no line, and nothing to cover.
        $result = new SmallCellSuppression(5)->apply([['A', '1'], ['B', '2'], ['C', '3'], ['D', '4'], ['E', '5']], [0, 1, 4, 5, 12]);

        self::assertSame(['counts' => [0, null, null, 5, 12], 'primary' => 2, 'complementary' => 0], $result);
    }

    public function testASmallCountAloneInItsLineTakesTheSmallestOtherWithIt(): void
    {
        // One dimension: the five rows make one line, whose total a reader may know.
        $result = new SmallCellSuppression(5)->apply([['A'], ['B'], ['C'], ['D'], ['E']], [30, 2, 0, 9, 7]);

        self::assertSame(['counts' => [30, null, 0, 9, null], 'primary' => 1, 'complementary' => 1], $result);
    }

    public function testTwoSmallCountsInALineAreEnough(): void
    {
        $result = new SmallCellSuppression(5)->apply([['A'], ['B'], ['C']], [2, 3, 40]);

        self::assertSame(['counts' => [null, null, 40], 'primary' => 2, 'complementary' => 0], $result);
    }

    public function testAZeroIsTakenOnlyWhenNothingElseIsLeft(): void
    {
        $result = new SmallCellSuppression(5)->apply([['A'], ['B']], [2, 0]);

        self::assertSame(['counts' => [null, null], 'primary' => 1, 'complementary' => 1], $result);
    }

    public function testTheFirstOfEqualCountsIsTaken(): void
    {
        $result = new SmallCellSuppression(5)->apply([['A'], ['B'], ['C']], [1, 8, 8]);

        self::assertSame([null, null, 8], $result['counts']);
    }

    public function testALineOfOneRowGivesNothingAway(): void
    {
        $result = new SmallCellSuppression(5)->apply([['A', 'x'], ['B', 'y']], [2, 50]);

        self::assertSame(['counts' => [null, 50], 'primary' => 1, 'complementary' => 0], $result);
    }

    public function testTheSuppressionSpreadsAcrossTheLinesOfATable(): void
    {
        // Region by year:
        //          2025  2026
        //   East     2    20
        //   West    15    30
        // East-2025 is suppressed; its row then takes East-2026, its column West-2025, and West-2026 follows from
        // both, so that no line holds a single suppressed count.
        $dimensions = [['East', '2025'], ['East', '2026'], ['West', '2025'], ['West', '2026']];
        $result = new SmallCellSuppression(5)->apply($dimensions, [2, 20, 15, 30]);

        self::assertSame(['counts' => [null, null, null, null], 'primary' => 1, 'complementary' => 3], $result);
    }

    public function testALargerTableKeepsWhatItCan(): void
    {
        //          2025  2026
        //   East     2     3
        //   West    15    30
        //   North   40    50
        // East holds two small counts: its row is safe; each year column then holds one, so West-2025 is taken for
        // 2025 and West-2026 for 2026, and the West row holds two. North stays.
        $dimensions = [['East', '2025'], ['East', '2026'], ['West', '2025'], ['West', '2026'], ['North', '2025'], ['North', '2026']];
        $result = new SmallCellSuppression(5)->apply($dimensions, [2, 3, 15, 30, 40, 50]);

        self::assertSame(['counts' => [null, null, null, null, 40, 50], 'primary' => 2, 'complementary' => 2], $result);
    }

    public function testASuppressionInALaterLineIsSpreadOnTheNextPass(): void
    {
        //          2025  2026  2027
        //   East     2    20     9
        //   West    15    30    40
        // The first pass takes West-2025 for its column, then East-2027 and West-2026 for the rows; the columns of
        // 2026 and 2027 now hold one suppressed count each, which a second pass covers.
        $dimensions = [['East', '2025'], ['East', '2026'], ['East', '2027'], ['West', '2025'], ['West', '2026'], ['West', '2027']];
        $result = new SmallCellSuppression(5)->apply($dimensions, [2, 20, 9, 15, 30, 40]);

        self::assertSame(['counts' => [null, null, null, null, null, null], 'primary' => 1, 'complementary' => 5], $result);
    }

    public function testASingleRowHasNoLine(): void
    {
        self::assertSame(['counts' => [null], 'primary' => 1, 'complementary' => 0], new SmallCellSuppression(5)->apply([['East', '2025']], [2]));
    }

    public function testTheOrderOfTheRowsChangesNothing(): void
    {
        self::assertSame([null, null, 8], new SmallCellSuppression(5)->apply([['A'], ['B'], ['C']], [1, 8, 8])['counts']);
        self::assertSame([8, null, null], new SmallCellSuppression(5)->apply([['C'], ['B'], ['A']], [8, 8, 1])['counts']);
    }

    public function testACorrectionTakesTheCountTakenBefore(): void
    {
        $earlier = $this->earlier(['A' => null, 'B' => null, 'C' => 15]);

        // C became the smallest: taking it would show B, and with C from the earlier file, give A.
        self::assertSame([null, null, 14], $this->oneLine([2, 15, 14], [$earlier]));
        self::assertSame([null, 15, null], $this->oneLine([2, 15, 14], []));
    }

    public function testACountAlreadyPublishedHidesNothing(): void
    {
        self::assertSame([null, 15, null], $this->oneLine([2, 15, 20], [$this->earlier(['A' => 9, 'B' => 15, 'C' => 18])]));
        self::assertSame([null, null, 20], $this->oneLine([2, 15, 20], [$this->earlier(['A' => 9, 'B' => 14, 'C' => 20])]));
    }

    public function testAnEarlierVersionThatGivesTheOnlySmallCountAwayRefusesTheTable(): void
    {
        $earlier = [$this->earlier(['A' => 9, 'B' => 15, 'C' => 20], '2025-12-31'), $this->earlier(['A' => 8, 'B' => 15, 'C' => 21], '2024-12-31')];

        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIs('The publication is refused: a reader would work out a small count by comparing this version with the one of 2025-12-31, still published; withdraw that one first.');

        $this->oneLine([2, 15, 20], $earlier);
    }

    public function testACountShownBeforeTheThresholdRoseRefusesTheTable(): void
    {
        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIs('The publication is refused: a reader would work out a small count by comparing this version with the one of 2025-12-31, still published; withdraw that one first.');

        $this->oneLine([4, 3, 20], [$this->earlier(['A' => 4, 'B' => 9, 'C' => 18])]);
    }

    public function testAZeroStillCoversACountWhenNothingElseIsLeft(): void
    {
        self::assertSame([null, null], new SmallCellSuppression(5)->apply([['A'], ['B']], [2, 0], [$this->earlier(['A' => 9, 'B' => 0])])['counts']);
    }

    public function testTheCountsHiddenBeforeStayHiddenWhileNothingElseChanges(): void
    {
        $earlier = $this->earlier(['A' => null, 'B' => null, 'C' => 15]);

        self::assertSame(['counts' => [null, null, 15], 'primary' => 0, 'complementary' => 2], new SmallCellSuppression(5)->apply([['A'], ['B'], ['C']], [6, 15, 15], [$earlier]));
        self::assertSame([6, 15, 16], $this->oneLine([6, 15, 16], [$earlier]), 'a count that changed says the table is another one');
    }

    public function testARowThatLeftTheTableStaysHidden(): void
    {
        $table = [['B'], ['C'], ['E']];

        self::assertSame([7, 15, 30], new SmallCellSuppression(5)->apply($table, [7, 15, 30], [$this->earlier(['A' => null, 'B' => null, 'C' => 15, 'D' => null])])['counts']);
        // A alone would stay hidden in the earlier file: B is hidden again, and E, which that file does not show, with it.
        self::assertSame([null, 15, null], new SmallCellSuppression(5)->apply($table, [7, 15, 30], [$this->earlier(['A' => null, 'B' => null, 'C' => 15])])['counts']);
    }

    public function testEachLineOfTheEarlierVersionIsChecked(): void
    {
        $table = [['A', '1'], ['B', '1'], ['C', '1'], ['D', '2'], ['E', '2'], ['F', '2']];
        $earlier = new EarlierCounts('2025-12-31', $table, [null, null, 15, null, null, 15]);

        self::assertSame([null, null, 15, null, null, 15], new SmallCellSuppression(5)->apply($table, [2, 3, 15, 6, 15, 15], [$earlier])['counts']);
    }

    public function testTheVersionToWithdrawIsOneThatShowsTheLine(): void
    {
        $earlier = [new EarlierCounts('2024-12-31', [['B', '1']], [15]), new EarlierCounts('2025-12-31', [['C', '2'], ['D', '2']], [20, 30])];

        $this->expectException(PublicationRefused::class);
        $this->expectExceptionMessageIsOrContains('the one of 2024-12-31, still published');

        new SmallCellSuppression(5)->apply([['C', '2'], ['D', '2'], ['A', '1'], ['B', '1']], [20, 30, 2, 15], $earlier);
    }

    public function testNoRowsGiveNoCounts(): void
    {
        self::assertSame(['counts' => [], 'primary' => 0, 'complementary' => 0], new SmallCellSuppression(5)->apply([], []));
    }

    /**
     * @param list<int>           $counts
     * @param list<EarlierCounts> $earlier
     *
     * @return list<?int>
     */
    private function oneLine(array $counts, array $earlier): array
    {
        return new SmallCellSuppression(5)->apply([['A'], ['B'], ['C']], $counts, $earlier)['counts'];
    }

    /**
     * @param array<string, ?int> $counts
     */
    private function earlier(array $counts, string $day = '2025-12-31'): EarlierCounts
    {
        return new EarlierCounts($day, array_map(static fn (string $row): array => [$row], array_keys($counts)), array_values($counts));
    }
}
