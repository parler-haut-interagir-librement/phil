<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit;

use Phil\Bench\BenchmarkRunner;
use Phil\Bench\Failure;
use Phil\Bench\Result;
use Phil\Bench\RunSettings;
use Phil\Bench\Tests\Unit\Fixture\ScriptedWorker;
use Phil\Bench\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BenchmarkRunner::class)]
#[CoversClass(Failure::class)]
#[CoversClass(Result::class)]
final class BenchmarkRunnerTest extends TestCase
{
    public function testAStableSeriesIsMeasuredOnce(): void
    {
        $worker = new ScriptedWorker(['f' => [$this->variant('benchIt', 3)]], [100, 101, 102]);

        $result = $this->only($worker, new RunSettings());

        self::assertInstanceOf(Result::class, $result);
        self::assertSame([100.0, 101.0, 102.0], $result->series->times());
        self::assertSame(1, $result->attempts);
        self::assertTrue($result->stable);
        self::assertCount(3, $worker->measured);
    }

    public function testAnUnstableSeriesIsMeasuredAgainWhole(): void
    {
        $worker = new ScriptedWorker(['f' => [$this->variant('benchIt', 2)]], [100, 200, 100, 102]);

        $result = $this->only($worker, new RunSettings());

        self::assertInstanceOf(Result::class, $result);
        self::assertSame([100.0, 102.0], $result->series->times());
        self::assertSame(2, $result->attempts);
        self::assertTrue($result->stable);
    }

    public function testTheSteadiestSeriesIsKeptWhenNoneIsStable(): void
    {
        $worker = new ScriptedWorker(['f' => [$this->variant('benchIt', 2)]], [100, 200, 100, 150, 100, 180]);

        $result = $this->only($worker, new RunSettings());

        self::assertInstanceOf(Result::class, $result);
        self::assertSame([100.0, 150.0], $result->series->times());
        self::assertSame(3, $result->attempts);
        self::assertFalse($result->stable);
    }

    public function testTheFirstOfTwoSeriesAsSteadyIsKept(): void
    {
        $worker = new ScriptedWorker(['f' => [$this->variant('benchIt', 2)]], [100, 200, 10, 20]);

        $result = $this->only($worker, new RunSettings(retries: 1));

        self::assertInstanceOf(Result::class, $result);
        self::assertSame([100.0, 200.0], $result->series->times());
    }

    public function testADeviationEqualToTheThresholdIsStable(): void
    {
        $worker = new ScriptedWorker(['f' => [$this->variant('benchIt', 2)]], [90, 110]);

        $result = $this->only($worker, new RunSettings(threshold: 10.0, retries: 0));

        self::assertInstanceOf(Result::class, $result);
        self::assertTrue($result->stable);
    }

    public function testOnlyTheAcceptedVariantsAreMeasuredWithTheSettingsOfTheRun(): void
    {
        $worker = new ScriptedWorker(['f' => [$this->variant('benchOther', 3), $this->variant('benchIt', 3)]], [100]);

        $result = $this->only($worker, new RunSettings('benchIt', iterations: 1));

        self::assertInstanceOf(Result::class, $result);
        self::assertSame('C::benchIt', $result->variant->name());
        self::assertSame(1, $result->variant->iterations);
        self::assertEquals([$result->variant], $worker->measured);
    }

    public function testAFailureDoesNotStopTheRun(): void
    {
        $worker = new ScriptedWorker(['f' => [$this->variant('benchIt', 1), $this->variant('benchLast', 1)]], [100]);

        $outcomes = iterator_to_array(new BenchmarkRunner($worker)->run(['missing', 'f']), false);

        self::assertCount(3, $outcomes);
        self::assertEquals(new Failure('missing', 'Unreadable: missing'), $outcomes[0]);
        self::assertInstanceOf(Result::class, $outcomes[1]);
        self::assertEquals(new Failure('C::benchLast', 'End of the script'), $outcomes[2]);
    }

    private function variant(string $method, int $iterations): Variant
    {
        return new Variant('f', 'C', $method, iterations: $iterations);
    }

    private function only(ScriptedWorker $worker, RunSettings $settings): Result|Failure
    {
        $outcomes = iterator_to_array(new BenchmarkRunner($worker)->run(['f'], $settings), false);

        self::assertCount(1, $outcomes);

        return $outcomes[0];
    }

    public function testAVariantIsMeasuredOnItsOwn(): void
    {
        $result = new BenchmarkRunner(new ScriptedWorker([], [7]))->measure(new Variant('f', 'C', 'm', iterations: 1), new RunSettings(iterations: 3));

        self::assertInstanceOf(Result::class, $result);
        self::assertSame([7.0], $result->series->times());
    }
}
