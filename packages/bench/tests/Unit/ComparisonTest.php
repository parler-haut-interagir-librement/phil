<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit;

use Phil\Bench\Comparison;
use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Measurement;
use Phil\Bench\Series;
use Phil\Bench\Verdict;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Comparison::class)]
final class ComparisonTest extends TestCase
{
    /**
     * @param list<int> $before
     * @param list<int> $after
     */
    #[DataProvider('times')]
    public function testTheVerdict(array $before, array $after, float $tolerance, Verdict $expected): void
    {
        $comparison = new Comparison($this->series($before), $this->series($after), $tolerance);

        self::assertSame($expected, $comparison->verdict);
        self::assertSame(Verdict::Slower === $expected, $comparison->isRegression());
    }

    /**
     * @return iterable<string, array{list<int>, list<int>, float, Verdict}>
     */
    public static function times(): iterable
    {
        yield 'slower' => [[100, 101, 102, 103], [120, 121, 122, 123], 5, Verdict::Slower];
        yield 'faster' => [[120, 121, 122, 123], [100, 101, 102, 103], 5, Verdict::Faster];
        yield 'slower within the tolerance' => [[100, 101, 102, 103], [120, 121, 122, 123], 25, Verdict::Same];
        yield 'faster within the tolerance' => [[120, 121, 122, 123], [100, 101, 102, 103], 25, Verdict::Same];
        yield 'at the tolerance' => [[100, 100, 100, 100], [110, 110, 110, 110], 10, Verdict::Same];
        yield 'faster at the tolerance' => [[100, 100, 100, 100], [90, 90, 90, 90], 10, Verdict::Same];
        yield 'at the significance' => [[100], range(200, 238), 5, Verdict::Slower];
        yield 'noise' => [[100, 180, 101, 170], [150, 160, 102, 190], 5, Verdict::Same];
        yield 'too few iterations' => [[100, 101, 102], [200, 201, 202], 5, Verdict::TooFew];
        yield 'nothing measured before' => [[0, 0, 0, 0], [1, 1, 1, 1], 0, Verdict::Same];
    }

    public function testTheChangeIsInPercentOfTheBaseline(): void
    {
        $comparison = new Comparison($this->series([200, 200, 200, 200]), $this->series([150, 150, 150, 150]));

        self::assertSame(-25.0, $comparison->change);
        self::assertEqualsWithDelta(2 / 70, $comparison->pValue, 1e-12);
        self::assertSame(0.0, new Comparison($this->series([0]), $this->series([1]))->change);
    }

    public function testOneMoreQueryIsARegressionWhateverTheTimes(): void
    {
        $before = $this->series([100], 2);

        self::assertTrue(new Comparison($before, $this->series([100], 3))->sendsMoreQueries());
        self::assertTrue(new Comparison($before, $this->series([100], 3))->isRegression());
        self::assertFalse(new Comparison($before, $this->series([100], 2))->isRegression());
        self::assertFalse(new Comparison($before, $this->series([100], 1))->isRegression());
        self::assertFalse(new Comparison($before, $this->series([100]))->isRegression());
        self::assertFalse(new Comparison($this->series([100]), $this->series([100], 3))->isRegression());
    }

    public function testTheDefaultToleranceIsFivePercent(): void
    {
        $before = $this->series([100, 100, 100, 100]);

        self::assertSame(Verdict::Same, new Comparison($before, $this->series([105, 105, 105, 105]))->verdict);
        self::assertSame(Verdict::Slower, new Comparison($before, $this->series([106, 106, 106, 106]))->verdict);
    }

    public function testANegativeToleranceIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidSetting('The tolerance is 0 or more, -1 given.'));

        new Comparison($this->series([1]), $this->series([1]), -1);
    }

    /**
     * @param list<int> $times
     */
    private function series(array $times, ?int $queries = null): Series
    {
        return new Series(array_map(static fn (int $time): Measurement => new Measurement($time, 1, 0, $queries), $times));
    }
}
