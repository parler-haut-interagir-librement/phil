<?php

declare(strict_types=1);

namespace Phil\Geo\Tests\Unit\Privacy;

use Phil\Geo\Coordinates;
use Phil\Geo\Distance;
use Phil\Geo\Exception\InvalidCoordinates;
use Phil\Geo\Privacy\Cell;
use Phil\Geo\Privacy\CellGrid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CellGrid::class)]
#[CoversClass(Cell::class)]
#[CoversClass(InvalidCoordinates::class)]
final class CellGridTest extends TestCase
{
    public function testEveryPositionOfACellIsBlurredToItsMiddle(): void
    {
        $grid = CellGrid::of(Distance::kilometers(1));
        $home = Coordinates::of(45.5017, -73.5673);
        $neighbour = Coordinates::of(45.5018, -73.5672);

        self::assertSame('5065:-5740', $grid->cellOf($home)->key());
        self::assertEquals($grid->cellOf($home), $grid->cellOf($neighbour));
        self::assertTrue($grid->blur($home)->equals($grid->blur($neighbour)));
        self::assertTrue($grid->blur($home)->equals($grid->center($grid->cellOf($home))));
        self::assertFalse($grid->blur($home)->equals($home));
        self::assertLessThan(800, $grid->blur($home)->distanceTo($home)->meters);
        self::assertTrue($grid->blur($grid->blur($home))->equals($grid->blur($home)), 'The middle of a cell is in it.');
    }

    public function testACellIsAsHighAndAsWideAsItsSideAwayFromTheEquator(): void
    {
        $grid = CellGrid::of(Distance::meters(500));
        [$southWest, $northEast] = $grid->bounds($grid->cellOf(Coordinates::of(60.0, 10.0)));

        self::assertEqualsWithDelta(500, $southWest->distanceTo(Coordinates::of($northEast->latitude, $southWest->longitude))->meters, 2);
        self::assertEqualsWithDelta(500, $southWest->distanceTo(Coordinates::of($southWest->latitude, $northEast->longitude))->meters, 3);
        self::assertSame(-1, $grid->cellOf(Coordinates::of(-0.001, -0.001))->row);
        self::assertSame(-1, $grid->cellOf(Coordinates::of(-0.001, -0.001))->column);
        self::assertSame(0, $grid->cellOf(Coordinates::of(0.0, 0.0))->column);
    }

    public function testTheCellsAtTheEdgesOfTheWorldAreClamped(): void
    {
        $grid = CellGrid::of(Distance::kilometers(1000));
        [$southWest, $northEast] = $grid->bounds($grid->cellOf(Coordinates::of(90.0, 180.0)));

        self::assertSame(90.0, $northEast->latitude);
        self::assertSame(180.0, $northEast->longitude);
        self::assertLessThanOrEqual(90.0, $southWest->latitude);

        [$southWest] = $grid->bounds($grid->cellOf(Coordinates::of(-90.0, -179.99)));

        self::assertSame(-90.0, $southWest->latitude);
        self::assertSame(-179.9999999, $southWest->longitude, 'Not -180, which is the same meridian as 180.');

        $top = $grid->bounds(new Cell(10, 0));
        self::assertSame(90.0, $top[1]->latitude);
        self::assertGreaterThan(0.0, $top[1]->longitude, 'Near a pole, a column is wide but not infinite.');
    }

    public function testTheSideIsKeptAndBounded(): void
    {
        self::assertSame(10.0, CellGrid::of(Distance::meters(10))->side->meters);
        self::assertSame(1_000_000.0, CellGrid::of(Distance::kilometers(1000))->side->meters);
    }

    #[DataProvider('sides')]
    public function testASideOutOfItsBoundsIsRefused(float $meters): void
    {
        $this->expectExceptionObject(InvalidCoordinates::cell($meters, 10.0, 1_000_000.0));

        CellGrid::of(Distance::meters($meters));
    }

    /**
     * @return iterable<string, array{float}>
     */
    public static function sides(): iterable
    {
        yield 'too narrow' => [9.99];
        yield 'too wide' => [1_000_000.01];
    }

    public function testTheMessageNamesTheBounds(): void
    {
        self::assertSame('A cell of a grid is 10 to 1000000 meters wide; 5 is not.', InvalidCoordinates::cell(5, 10, 1_000_000)->getMessage());
    }
}
