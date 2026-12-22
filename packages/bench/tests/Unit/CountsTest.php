<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit;

use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Measurement;
use Phil\Bench\RunSettings;
use Phil\Bench\Series;
use Phil\Bench\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Measurement::class)]
#[CoversClass(RunSettings::class)]
#[CoversClass(Series::class)]
final class CountsTest extends TestCase
{
    public function testTheCountsOfASeriesAreItsHighest(): void
    {
        $series = new Series([new Measurement(1, 4, 0, 6, -8), new Measurement(1, 4, 0, 12, 400), new Measurement(1, 4, 0)]);

        self::assertSame(3.0, $series->queries());
        self::assertSame(100.0, $series->retainedMemory());
        self::assertSame(-2.0, $series->measurements[0]->retainedMemoryPerRevolution());
    }

    public function testWhatIsNotCountedIsNotZero(): void
    {
        $series = new Series([new Measurement(1, 1, 0)]);

        self::assertNull($series->queries());
        self::assertNull($series->retainedMemory());
        self::assertSame(0.0, new Series([new Measurement(1, 1, 0), new Measurement(1, 1, 0, 0)])->queries());
        self::assertSame(0.0, new Series([new Measurement(1, 1, 0, 0, 0)])->queries());
    }

    public function testANegativeNumberOfQueriesIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidSetting('A number of queries is 0 or more, -1 given.'));

        new Measurement(1, 1, 0, -1);
    }

    public function testTheMinimumRaisesTheIterationsThatAreFewer(): void
    {
        $three = new Variant('f', 'C', 'm', iterations: 3);

        self::assertSame(3, new RunSettings()->applyTo($three)->iterations);
        self::assertSame(1, new RunSettings()->applyTo($three->with(iterations: 1))->iterations);
        self::assertSame(5, new RunSettings(minimumIterations: 5)->applyTo($three)->iterations);
        self::assertSame(20, new RunSettings(minimumIterations: 5)->applyTo($three->with(iterations: 20))->iterations);
        self::assertSame(2, new RunSettings(iterations: 2, minimumIterations: 5)->applyTo($three)->iterations);
    }

    public function testAMinimumOfNoIterationIsRefused(): void
    {
        $this->expectExceptionObject(new InvalidSetting('The minimum of iterations is 1 or more, 0 given.'));

        new RunSettings(minimumIterations: 0);
    }
}
