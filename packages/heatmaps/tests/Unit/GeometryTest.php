<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Tests\Unit;

use Phil\Heatmaps\Exception\InvalidHeatmapValue;
use Phil\Heatmaps\ExcludedArea;
use Phil\Heatmaps\Point;
use Phil\Heatmaps\ScrollBand;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Point::class)]
#[CoversClass(ExcludedArea::class)]
#[CoversClass(ScrollBand::class)]
#[CoversClass(InvalidHeatmapValue::class)]
final class GeometryTest extends TestCase
{
    public function testAPointIsTwoFractionsOfThePageEdgesIncluded(): void
    {
        $point = Point::of(0.0, 1.0);

        self::assertSame(0.0, $point->x);
        self::assertSame(1.0, $point->y);
    }

    /**
     * @return iterable<string, array{float, float}>
     */
    public static function outsideThePage(): iterable
    {
        yield 'left' => [-0.001, 0.5];
        yield 'right' => [1.001, 0.5];
        yield 'above' => [0.5, -0.001];
        yield 'below' => [0.5, 1.001];
        yield 'not a number' => [\NAN, 0.5];
        yield 'infinite' => [0.5, \INF];
    }

    #[DataProvider('outsideThePage')]
    public function testAPointOutsideThePageIsRefused(float $x, float $y): void
    {
        $this->expectException(InvalidHeatmapValue::class);
        $this->expectExceptionMessageMatches('/^A point is two fractions from 0 to 1; \(.+, .+\) was given\.$/');

        Point::of($x, $y);
    }

    public function testAnExcludedAreaHoldsItsEdges(): void
    {
        $area = ExcludedArea::between(Point::of(0.2, 0.4), Point::of(0.6, 0.8));

        self::assertTrue($area->contains(Point::of(0.2, 0.4)));
        self::assertTrue($area->contains(Point::of(0.6, 0.8)));
        self::assertTrue($area->contains(Point::of(0.4, 0.6)));
        self::assertFalse($area->contains(Point::of(0.19, 0.6)));
        self::assertFalse($area->contains(Point::of(0.61, 0.6)));
        self::assertFalse($area->contains(Point::of(0.4, 0.39)));
        self::assertFalse($area->contains(Point::of(0.4, 0.81)));
    }

    /**
     * @return iterable<string, array{Point, Point}>
     */
    public static function reversedCorners(): iterable
    {
        yield 'no width' => [Point::of(0.5, 0.1), Point::of(0.5, 0.9)];
        yield 'no height' => [Point::of(0.1, 0.5), Point::of(0.9, 0.5)];
        yield 'reversed' => [Point::of(0.9, 0.9), Point::of(0.1, 0.1)];
    }

    #[DataProvider('reversedCorners')]
    public function testAnExcludedAreaRunsFromTopLeftToBottomRight(Point $from, Point $to): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('An excluded area runs from its top left corner to its bottom right corner.'));

        ExcludedArea::between($from, $to);
    }

    public function testADepthFallsInTheBandItHasFullyReached(): void
    {
        self::assertSame(0, ScrollBand::ofDepth(0.0)->index);
        self::assertSame(0, ScrollBand::ofDepth(0.049)->index);
        self::assertSame(1, ScrollBand::ofDepth(0.05)->index);
        self::assertSame(19, ScrollBand::ofDepth(0.999)->index);
        self::assertSame(20, ScrollBand::ofDepth(1.0)->index);
        self::assertSame(85, ScrollBand::ofDepth(0.86)->percent());
    }

    public function testABandIsReadBackFromItsIndex(): void
    {
        self::assertSame(0, ScrollBand::at(0)->percent());
        self::assertSame(100, ScrollBand::at(20)->percent());
    }

    public function testADepthOutsideThePageIsRefused(): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('A scroll depth is a fraction from 0 to 1; 1.500000 was given.'));

        ScrollBand::ofDepth(1.5);
    }

    public function testABandBelowTheTopIsRefused(): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('A scroll band is from 0 to 20; -1 was given.'));

        ScrollBand::at(-1);
    }

    public function testABandPastTheBottomIsRefused(): void
    {
        $this->expectExceptionObject(InvalidHeatmapValue::because('A scroll band is from 0 to 20; 21 was given.'));

        ScrollBand::at(21);
    }
}
