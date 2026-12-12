<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit\Grid;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\Grid\GridCell;
use Phil\Heatmaps\Point;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GridCell::class)]
#[CoversClass(InvalidHeatmapValue::class)]
final class GridCellTest extends TestCase
{
    public function testTheWholePageIsTheOnlyCellOfLevelZero(): void
    {
        $page = GridCell::page();

        self::assertSame('0/0/0', $page->toString());
        self::assertSame(1.0, $page->size());
        self::assertSame(0.0, $page->left());
        self::assertSame(0.0, $page->top());
    }

    public function testACellKnowsWhereItLies(): void
    {
        $cell = GridCell::of(3, 5, 2);

        self::assertSame(3, $cell->level);
        self::assertSame(5, $cell->column);
        self::assertSame(2, $cell->row);
        self::assertSame(0.125, $cell->size());
        self::assertSame(0.625, $cell->left());
        self::assertSame(0.25, $cell->top());
        self::assertSame('3/5/2', (string) $cell);
    }

    public function testTheFinestLevelHas256ColumnsAndRows(): void
    {
        self::assertSame('8/255/255', GridCell::of(8, 255, 255)->toString());
    }

    /**
     * @return iterable<string, array{int, int, int, string}>
     */
    public static function outsideTheGrid(): iterable
    {
        yield 'level below 0' => [-1, 0, 0, 'A grid level is from 0 to 8; -1 was given.'];
        yield 'level past the finest' => [9, 0, 0, 'A grid level is from 0 to 8; 9 was given.'];
        yield 'column before the first' => [2, -1, 0, 'Level 2 has columns and rows from 0 to 3; (-1, 0) was given.'];
        yield 'column past the last' => [2, 4, 0, 'Level 2 has columns and rows from 0 to 3; (4, 0) was given.'];
        yield 'row before the first' => [2, 0, -1, 'Level 2 has columns and rows from 0 to 3; (0, -1) was given.'];
        yield 'row past the last' => [2, 0, 4, 'Level 2 has columns and rows from 0 to 3; (0, 4) was given.'];
    }

    #[DataProvider('outsideTheGrid')]
    public function testACellOutsideTheGridIsRefused(int $level, int $column, int $row, string $message): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because($message));

        GridCell::of($level, $column, $row);
    }

    public function testAPointFallsInTheCellOfEachLevelThatHoldsIt(): void
    {
        $point = Point::of(0.7, 0.3);

        self::assertSame('0/0/0', GridCell::containing($point, 0)->toString());
        self::assertSame('1/1/0', GridCell::containing($point, 1)->toString());
        self::assertSame('2/2/1', GridCell::containing($point, 2)->toString());
        self::assertSame('3/5/2', GridCell::containing($point, 3)->toString());
    }

    public function testAPointOnTheRightOrBottomEdgeFallsInTheLastCell(): void
    {
        self::assertSame('2/3/3', GridCell::containing(Point::of(1.0, 1.0), 2)->toString());
        self::assertSame('2/0/0', GridCell::containing(Point::of(0.0, 0.0), 2)->toString());
        self::assertSame('2/2/2', GridCell::containing(Point::of(0.5, 0.5), 2)->toString());
    }

    public function testACellSplitsIntoFourInReadingOrder(): void
    {
        self::assertSame(
            ['3/4/2', '3/5/2', '3/4/3', '3/5/3'],
            array_map(static fn (GridCell $cell): string => $cell->toString(), GridCell::of(2, 2, 1)->children()),
        );
    }

    public function testACellOfTheFinestLevelHasNoChildren(): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('A cell of level 8, the finest, has no children.'));

        GridCell::of(8, 0, 0)->children();
    }

    public function testACellIsReadBackFromItsString(): void
    {
        $cell = GridCell::fromString('8/128/0');

        self::assertSame(8, $cell->level);
        self::assertSame(128, $cell->column);
        self::assertSame(0, $cell->row);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notCells(): iterable
    {
        yield 'empty' => [''];
        yield 'two parts' => ['1/0'];
        yield 'leading zero' => ['1/01/0'];
        yield 'sign' => ['1/-1/0'];
        yield 'four digits' => ['1/1000/0'];
        yield 'trailing text' => ['1/0/0x'];
        yield 'leading text' => ['x1/0/0'];
        yield 'trailing new line' => ["1/0/0\n"];
    }

    #[DataProvider('notCells')]
    public function testAStringThatIsNoCellIsRefused(string $value): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because(\sprintf('"%s" is not a grid cell in level/column/row form.', $value)));

        GridCell::fromString($value);
    }

    public function testAStringOutsideTheGridIsRefused(): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('Level 1 has columns and rows from 0 to 1; (2, 0) was given.'));

        GridCell::fromString('1/2/0');
    }
}
