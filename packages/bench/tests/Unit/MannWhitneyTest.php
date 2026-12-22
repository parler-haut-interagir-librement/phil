<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit;

use Phil\Bench\MannWhitney;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(MannWhitney::class)]
final class MannWhitneyTest extends TestCase
{
    /**
     * Counted by hand, over the ways to choose the ranks of the first series.
     *
     * @param non-empty-list<float> $first
     * @param non-empty-list<float> $second
     */
    #[DataProvider('series')]
    public function testTheProbabilityIsExact(array $first, array $second, float $expected): void
    {
        self::assertEqualsWithDelta($expected, MannWhitney::pValue($first, $second), 1e-12);
        self::assertEqualsWithDelta($expected, MannWhitney::pValue($second, $first), 1e-12);
    }

    /**
     * @return iterable<string, array{non-empty-list<float>, non-empty-list<float>, float}>
     */
    public static function series(): iterable
    {
        yield 'apart' => [[1.0, 2.0, 3.0, 4.0, 5.0], [6.0, 7.0, 8.0, 9.0, 10.0], 2 / 252];
        yield 'one exchange' => [[1.0, 2.0, 3.0, 4.0, 6.0], [5.0, 7.0, 8.0, 9.0, 10.0], 4 / 252];
        yield 'sizes that differ' => [[1.0, 2.0], [3.0, 4.0, 5.0], 2 / 10];
        yield 'the same times' => [[1.0, 1.0, 1.0], [1.0, 1.0, 1.0], 1.0];
        yield 'interleaved' => [[1.0, 4.0], [2.0, 3.0], 1.0];
        yield 'a tie between the series' => [[1.0, 2.0], [2.0, 3.0], 4 / 6];
        yield 'a tie of the largest' => [[1.0, 2.0], [3.0, 3.0], 2 / 6];
    }

    #[TestWith([3, 3, 0.1])]
    #[TestWith([4, 4, 2 / 70])]
    #[TestWith([5, 3, 2 / 56])]
    #[TestWith([1, 1, 1.0])]
    public function testTheLowestProbabilityOfTheSizes(int $first, int $second, float $expected): void
    {
        self::assertGreaterThan(0, $first);
        self::assertGreaterThan(0, $second);
        self::assertEqualsWithDelta($expected, MannWhitney::lowestPValue($first, $second), 1e-12);
    }
}
