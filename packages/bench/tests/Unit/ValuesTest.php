<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit;

use Phil\Bench\Attribute\WorkerMode;
use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Measurement;
use Phil\Bench\RunSettings;
use Phil\Bench\Series;
use Phil\Bench\Variant;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(InvalidSetting::class)]
#[CoversClass(Measurement::class)]
#[CoversClass(RunSettings::class)]
#[CoversClass(Series::class)]
#[CoversClass(Variant::class)]
final class ValuesTest extends TestCase
{
    public function testASeriesReadsTheTimeOfOneRevolution(): void
    {
        $series = new Series([new Measurement(1000, 4, 10), new Measurement(1200, 4, 30), new Measurement(1400, 4, 20)]);

        self::assertSame([250.0, 300.0, 350.0], $series->times());
        self::assertSame(300.0, $series->mean());
        self::assertEqualsWithDelta(300.0, $series->mode(), 0.2);
        self::assertEqualsWithDelta(13.608, $series->relativeDeviation(), 0.001);
        self::assertSame(30, $series->peakMemory());
    }

    public function testTheSmallestValuesAreAccepted(): void
    {
        self::assertSame(0.0, new Measurement(0, 1, 0)->nanosecondsPerRevolution());
        self::assertSame(0, new Variant('f', 'C', 'benchIt', '', 1, 1, 0)->warmup);
        self::assertSame(0, new RunSettings(threshold: 0.0, retries: 0)->retries);
    }

    /**
     * @param callable(): object $build
     */
    #[DataProvider('invalidValues')]
    public function testAnInvalidValueIsRefused(string $message, callable $build): void
    {
        $this->expectExceptionObject(new InvalidSetting($message));

        $build();
    }

    /**
     * @return iterable<string, array{string, callable(): object}>
     */
    public static function invalidValues(): iterable
    {
        yield 'time' => ['A measured time is 0 or more, -1 given.', static fn (): object => new Measurement(-1, 1, 0)];
        yield 'measured revolutions' => ['A number of revolutions is 1 or more, 0 given.', static fn (): object => new Measurement(1, 0, 0)];
        yield 'memory' => ['A peak of memory is 0 or more, -1 given.', static fn (): object => new Measurement(1, 1, -1)];
        yield 'revolutions' => ['A number of revolutions is 1 or more, 0 given.', static fn (): object => new Variant('f', 'C', 'm', revolutions: 0)];
        yield 'iterations' => ['A number of iterations is 1 or more, 0 given.', static fn (): object => new Variant('f', 'C', 'm', iterations: 0)];
        yield 'warm-up' => ['A warm-up is 0 or more, -1 given.', static fn (): object => new Variant('f', 'C', 'm', warmup: -1)];
        yield 'replaced revolutions' => ['A number of revolutions is 1 or more, 0 given.', static fn (): object => new RunSettings(revolutions: 0)];
        yield 'replaced iterations' => ['A number of iterations is 1 or more, 0 given.', static fn (): object => new RunSettings(iterations: 0)];
        yield 'replaced warm-up' => ['A warm-up is 0 or more, -1 given.', static fn (): object => new RunSettings(warmup: -1)];
        yield 'threshold' => ['The threshold is 0 or more, NAN given.', static fn (): object => new RunSettings(threshold: \NAN)];
        yield 'negative threshold' => ['The threshold is 0 or more, -0.5 given.', static fn (): object => new RunSettings(threshold: -0.5)];
        yield 'retries' => ['The number of retries is 0 or more, -1 given.', static fn (): object => new RunSettings(retries: -1)];
        yield 'series' => ['A series holds at least one measurement.', static fn (): object => new Series([])];
    }

    public function testTheNameOfAVariantHoldsItsParameterSet(): void
    {
        self::assertSame('App\ABench::benchIt', new Variant('f', 'App\ABench', 'benchIt')->name());
        self::assertSame('App\ABench::benchIt (large)', new Variant('f', 'App\ABench', 'benchIt', 'large')->name());
    }

    public function testARunIsNarrowedByNameAndByGroup(): void
    {
        $variant = new Variant('f', 'App\ÉtéBench', 'benchIt', 'large', groups: ['fast', 'db']);

        self::assertTrue(new RunSettings()->accepts($variant));
        self::assertTrue(new RunSettings('étébench::BENCHIT (large)')->accepts($variant));
        self::assertFalse(new RunSettings('benchOther')->accepts($variant));
        self::assertTrue(new RunSettings(groups: ['slow', 'db'])->accepts($variant));
        self::assertFalse(new RunSettings(groups: ['slow'])->accepts($variant));
        self::assertFalse(new RunSettings('benchOther', ['db'])->accepts($variant));
    }

    public function testARunReplacesOnlyTheSettingsItIsGiven(): void
    {
        $variant = new Variant('f', 'C', 'm', 's', 10, 20, 30, ['g'], ['b'], ['a']);

        self::assertEquals($variant, new RunSettings()->applyTo($variant));
        self::assertEquals(new Variant('f', 'C', 'm', 's', 1, 2, 0, ['g'], ['b'], ['a']), new RunSettings(revolutions: 1, iterations: 2, warmup: 0)->applyTo($variant));
    }

    public function testReplacedRevolutionsLeaveARequestToEachTenant(): void
    {
        $twoTenants = new Variant('f', 'C', 'm', revolutions: 10, workerMode: new WorkerMode(tenants: ['north', 'south']));
        $noTenant = new Variant('f', 'C', 'm', revolutions: 10, workerMode: new WorkerMode());

        self::assertSame(2, new RunSettings(revolutions: 1)->applyTo($twoTenants)->revolutions);
        self::assertSame(3, new RunSettings(revolutions: 3)->applyTo($twoTenants)->revolutions);
        self::assertSame(10, new RunSettings()->applyTo($twoTenants)->revolutions);
        self::assertSame(1, new RunSettings(revolutions: 1)->applyTo($noTenant)->revolutions);
    }

    public function testAnAttributeWithTooFewRevolutionsIsLeftToTheWorkerToRefuse(): void
    {
        $variant = new Variant('f', 'C', 'm', revolutions: 1, workerMode: new WorkerMode(tenants: ['north', 'south']));

        self::assertSame(1, new RunSettings()->applyTo($variant)->revolutions);
    }
}
