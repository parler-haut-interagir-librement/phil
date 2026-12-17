<?php

declare(strict_types=1);

namespace Phil\OpenData\Tests\Unit;

use Phil\OpenData\SmallCellSuppression;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SmallCellSuppression::class)]
final class SmallCellSuppressionTest extends TestCase
{
    public function testItSuppressesTheCountsUnderTheThresholdButNotZero(): void
    {
        $result = new SmallCellSuppression(5)->apply([], [0, 1, 4, 5, 12]);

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

    public function testNoRowsGiveNoCounts(): void
    {
        self::assertSame(['counts' => [], 'primary' => 0, 'complementary' => 0], new SmallCellSuppression(5)->apply([], []));
    }
}
