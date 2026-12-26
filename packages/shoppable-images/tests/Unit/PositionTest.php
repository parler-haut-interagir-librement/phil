<?php

declare(strict_types=1);

namespace Phil\ShoppableImages\Tests\Unit;

use Phil\ShoppableImages\Exception\InvalidShoppableImage;
use Phil\ShoppableImages\Position;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Position::class)]
#[CoversClass(InvalidShoppableImage::class)]
final class PositionTest extends TestCase
{
    public function testTheCornersAndTheEdgesAreOnTheImage(): void
    {
        $origin = new Position(0, 0);
        $end = new Position(10_000, 10_000);

        self::assertSame([0, 0, '0%', '0%'], [$origin->x, $origin->y, $origin->left(), $origin->top()]);
        self::assertSame(['100%', '100%'], [$end->left(), $end->top()]);
    }

    /**
     * @return iterable<string, array{int, int}>
     */
    public static function outside(): iterable
    {
        yield 'left of the image' => [-1, 0];
        yield 'right of the image' => [10_001, 0];
        yield 'above the image' => [0, -1];
        yield 'below the image' => [0, 10_001];
    }

    #[DataProvider('outside')]
    public function testAPointOutsideTheImageIsRefused(int $x, int $y): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains(\sprintf('between 0 and 10000 hundredths of a percent; got %d, %d.', $x, $y));

        new Position($x, $y);
    }

    /**
     * @return iterable<string, array{float, float, int, int}>
     */
    public static function percents(): iterable
    {
        yield 'x down, y up' => [12.344, 40.006, 1234, 4001];
        yield 'x up, y down' => [12.346, 40.004, 1235, 4000];
        yield 'just outside, rounded to the edges' => [-0.004, 100.004, 0, 10_000];
        yield 'just outside, the other way round' => [100.004, -0.004, 10_000, 0];
    }

    #[DataProvider('percents')]
    public function testPercentRoundsToTheNearestHundredth(float $x, float $y, int $hundredthsX, int $hundredthsY): void
    {
        $position = Position::percent($x, $y);

        self::assertSame([$hundredthsX, $hundredthsY], [$position->x, $position->y]);
    }

    /**
     * @return iterable<string, array{float, float, string}>
     */
    public static function percentsOutside(): iterable
    {
        yield 'right of the image' => [100.01, 0, 'got 10001, 0.'];
        yield 'below the image' => [0, 100.01, 'got 0, 10001.'];
        yield 'left of the image' => [-0.01, 0, 'got -1, 0.'];
        yield 'above the image' => [0, -0.01, 'got 0, -1.'];
        yield 'too far right for an integer' => [1e300, 0, 'got 10100, 0.'];
        yield 'too far down for an integer' => [0, 1e300, 'got 0, 10100.'];
        yield 'too far left for an integer' => [-1e300, 0, 'got -100, 0.'];
        yield 'too far up for an integer' => [0, -1e300, 'got 0, -100.'];
        yield 'not a number across' => [\NAN, 0, 'a finite number'];
        yield 'not a number down' => [0, \NAN, 'a finite number'];
        yield 'infinite across' => [\INF, 0, 'a finite number'];
        yield 'infinite down' => [0, -\INF, 'a finite number'];
    }

    #[DataProvider('percentsOutside')]
    public function testPercentOutsideTheImageIsRefused(float $x, float $y, string $reason): void
    {
        $this->expectException(InvalidShoppableImage::class);
        $this->expectExceptionMessageIsOrContains($reason);

        Position::percent($x, $y);
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function lengths(): iterable
    {
        yield 'whole' => [4000, '40%'];
        yield 'tenths' => [1250, '12.5%'];
        yield 'hundredths' => [1205, '12.05%'];
        yield 'below one percent' => [7, '0.07%'];
        yield 'hundredths without trailing zero' => [3333, '33.33%'];
        yield 'near the end' => [9950, '99.5%'];
    }

    #[DataProvider('lengths')]
    public function testTheCssLengthsCarryNoTrailingZero(int $hundredths, string $css): void
    {
        $position = new Position($hundredths, $hundredths);

        self::assertSame([$css, $css], [$position->left(), $position->top()]);
    }
}
