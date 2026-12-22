<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit;

use Phil\Bench\Statistics;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(Statistics::class)]
final class StatisticsTest extends TestCase
{
    public function testTheDeviationIsInPercentOfTheMean(): void
    {
        self::assertSame(5.0, Statistics::mean([2.0, 4.0, 4.0, 4.0, 5.0, 5.0, 7.0, 9.0]));
        self::assertSame(40.0, Statistics::relativeDeviation([2.0, 4.0, 4.0, 4.0, 5.0, 5.0, 7.0, 9.0]));
        self::assertSame(0.0, Statistics::relativeDeviation([3.0]));
        self::assertSame(0.0, Statistics::relativeDeviation([0.0, 0.0]));
    }

    public function testTheModeOfEqualValuesIsTheirValue(): void
    {
        self::assertSame(3.7, Statistics::mode([3.7]));
        self::assertSame(3.7, Statistics::mode([3.7, 3.7, 3.7]));
    }

    /**
     * The expected values are those PHPBench 1.7 gives for the same times: the two tools can be compared.
     */
    public function testTheModeIsTheOneOfPhpBench(): void
    {
        self::assertEqualsWithDelta(10.1761252446184, Statistics::mode([10.0, 10.2, 10.1, 10.3, 19.0]), 1e-9);
        self::assertEqualsWithDelta(4.51859099804306, Statistics::mode([1.0, 2.0, 2.5, 7.0, 7.1, 7.4, 30.0]), 1e-9);
        self::assertEqualsWithDelta(5.0, Statistics::mode([4.0, 6.0]), 1e-9);
    }

    public function testTheModeMayBeTheLowestOrTheHighestValue(): void
    {
        self::assertSame(1.0, Statistics::mode([...array_fill(0, 40, 1.0), 9.0]));
        self::assertSame(9.0, Statistics::mode([...array_fill(0, 40, 9.0), 1.0]));
    }

    public function testTheModeStaysAmongTheValuesWhateverTheirOrder(): void
    {
        $random = new Randomizer(new Mt19937(124));

        for ($case = 0; $case < 50; ++$case) {
            $values = array_map(static fn (): float => $random->getFloat(1, 1e6), range(1, $random->getInt(2, 12)));
            $mode = Statistics::mode($values);

            self::assertGreaterThanOrEqual(min($values), $mode);
            self::assertLessThanOrEqual(max($values), $mode);
            self::assertEqualsWithDelta($mode, Statistics::mode(array_reverse($values)), 1e-6 * $mode);
        }
    }
}
