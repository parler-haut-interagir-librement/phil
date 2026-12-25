<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Domain;

use Phil\MediaBundle\Domain\Media\Orientation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Orientation::class)]
final class OrientationTest extends TestCase
{
    /**
     * Of a file of 10 × 6 pixels: the size of its picture, where the point (0.2, 0.1) of the file is on it, and the
     * area of the file that shows its area of 3 × 2 pixels at (1, 2).
     *
     * @return iterable<string, array{Orientation, bool, int, array{int, int}, array{float, float}, array{int, int, int, int}}>
     */
    public static function orientations(): iterable
    {
        yield 'upright' => [Orientation::Upright, false, 0, [10, 6], [0.2, 0.1], [1, 2, 3, 2]];
        yield 'mirrored' => [Orientation::Mirrored, true, 0, [10, 6], [0.8, 0.1], [6, 2, 3, 2]];
        yield 'half-turn' => [Orientation::HalfTurn, false, 180, [10, 6], [0.8, 0.9], [6, 2, 3, 2]];
        yield 'mirrored half-turn' => [Orientation::MirroredHalfTurn, true, 180, [10, 6], [0.2, 0.9], [1, 2, 3, 2]];
        yield 'mirrored counter-clockwise' => [Orientation::MirroredCounterClockwise, true, 270, [6, 10], [0.1, 0.2], [2, 1, 2, 3]];
        yield 'clockwise' => [Orientation::Clockwise, false, 90, [6, 10], [0.9, 0.2], [2, 2, 2, 3]];
        yield 'mirrored clockwise' => [Orientation::MirroredClockwise, true, 90, [6, 10], [0.9, 0.8], [6, 2, 2, 3]];
        yield 'counter-clockwise' => [Orientation::CounterClockwise, false, 270, [6, 10], [0.1, 0.8], [6, 1, 2, 3]];
    }

    /**
     * @param array{int, int}           $size
     * @param array{float, float}       $point
     * @param array{int, int, int, int} $area
     */
    #[DataProvider('orientations')]
    public function testSizesPointsAndAreasFollowTheRotation(Orientation $orientation, bool $mirrors, int $degrees, array $size, array $point, array $area): void
    {
        self::assertSame([$mirrors, $degrees, 6 === $size[0]], [$orientation->mirrors(), $orientation->degrees(), $orientation->swapsSides()]);
        self::assertSame($size, $orientation->size(10, 6));
        self::assertEqualsWithDelta($point, $orientation->point(0.2, 0.1), 1e-9);
        self::assertSame($area, $orientation->storedArea(1, 2, 3, 2, ...$size));
    }
}
