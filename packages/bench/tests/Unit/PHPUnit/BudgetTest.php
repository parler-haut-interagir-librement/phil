<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\PHPUnit;

use Override;
use Phil\Bench\Contract\Worker;
use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Measurement;
use Phil\Bench\PHPUnit\BenchmarkBudgets;
use Phil\Bench\PHPUnit\Budget;
use Phil\Bench\RunSettings;
use Phil\Bench\Series;
use Phil\Bench\Tests\Unit\Fixture\CountingWorker;
use Phil\Bench\Tests\Unit\Fixture\ProcessSubject;
use Phil\Bench\Tests\Unit\Fixture\ProvidersSubject;
use Phil\Bench\Tests\Unit\Fixture\QueriesSubject;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\CoversTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\ExpectationFailedException;

#[CoversClass(Budget::class)]
#[CoversTrait(BenchmarkBudgets::class)]
final class BudgetTest extends BudgetTestCase
{
    private static ?Worker $worker = null;

    #[Override]
    protected function tearDown(): void
    {
        self::$worker = null;
    }

    /**
     * @param list<string> $expected
     */
    #[DataProvider('budgets')]
    public function testWhatGoesOverTheBudgetIsNamed(Budget $budget, array $expected): void
    {
        self::assertSame($expected, $budget->excesses(new Series([new Measurement(8_000_000, 4, 2048, 10, 4096)])));
    }

    /**
     * @return iterable<string, array{Budget, list<string>}>
     */
    public static function budgets(): iterable
    {
        yield 'at every limit' => [new Budget(2.5, 2048, 1024, 2.0), []];
        yield 'queries' => [new Budget(queries: 2), ['2.5 queries, for 2 at most']];
        yield 'peak memory' => [new Budget(peakMemory: 1024), ['a peak of 2.0 KiB, for 1.0 KiB at most']];
        yield 'retained memory' => [new Budget(retainedMemory: 0), ['1.0 KiB retained by a request, for 0 B at most']];
        yield 'time' => [new Budget(milliseconds: 1.5), ['2.000 ms, for 1.500 ms at most']];
        yield 'several' => [new Budget(queries: 0, milliseconds: 0), ['2.5 queries, for 0 at most', '2.000 ms, for 0.0 ns at most']];
    }

    public function testACountThatIsMissingIsNotWithinTheBudget(): void
    {
        self::assertSame([
            'its queries are not counted: the benchmark does not implement Phil\Bench\Contract\CountsQueries',
            'its retained memory is not measured: the subject has no attribute Phil\Bench\Attribute\WorkerMode',
        ], new Budget(queries: 1, retainedMemory: 1)->excesses(new Series([new Measurement(1, 1, 0)])));
    }

    public function testAnAverageOfQueriesIsRounded(): void
    {
        self::assertSame(['1.33 queries, for 1 at most'], new Budget(queries: 1)->excesses(new Series([new Measurement(1, 3, 0, 4)])));
    }

    public function testABudgetLimitsSomething(): void
    {
        $this->expectExceptionObject(new InvalidSetting('A budget limits something: queries, memory or time.'));

        new Budget();
    }

    /**
     * @param array<string, int> $limits
     */
    #[TestWith([['queries' => -1], 'queries'])]
    #[TestWith([['peakMemory' => -1], 'peak memory'])]
    #[TestWith([['retainedMemory' => -1], 'retained memory'])]
    #[TestWith([['queries' => 1, 'milliseconds' => -1], 'time'])]
    public function testANegativeLimitIsRefused(array $limits, string $name): void
    {
        $this->expectExceptionObject(new InvalidSetting('A budget of '.$name.' is 0 or more, -1 given.'));

        new Budget(...$limits);
    }

    public function testASubjectWithinItsBudgetPasses(): void
    {
        self::assertWithinBudget(new Budget(queries: 3), QueriesSubject::class, 'benchThreeQueries');
    }

    public function testASubjectOverItsBudgetFails(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageMatches('/^'.preg_quote(QueriesSubject::class, '/').'::benchThreeQueries is over its budget: 3 queries, for 2 at most\./');

        self::assertWithinBudget(new Budget(queries: 2), QueriesSubject::class, 'benchThreeQueries');
    }

    public function testASubjectThatFailsIsNotWithinItsBudget(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageMatches('/benchThrow is over its budget: RuntimeException: Broken/');

        self::assertWithinBudget(new Budget(milliseconds: 1000), ProcessSubject::class, 'benchThrow');
    }

    public function testAnUnknownSubjectFails(): void
    {
        $this->expectException(ExpectationFailedException::class);
        $this->expectExceptionMessageMatches('/^'.preg_quote(QueriesSubject::class, '/').' has no subject benchAbsent\(\)\./');

        self::assertWithinBudget(new Budget(queries: 3), QueriesSubject::class, 'benchAbsent');
    }

    /**
     * @param list<int> $expected
     */
    #[TestWith([null, [1, 1, 1, 1]])]
    #[TestWith([new RunSettings(iterations: 2), [2, 2, 2, 2, 2, 2, 2, 2]])]
    public function testEverySetIsMeasuredOnceUnlessTheSettingsSayMore(?RunSettings $settings, array $expected): void
    {
        self::$worker = new CountingWorker();
        $worker = self::$worker;
        self::assertWithinBudget(new Budget(milliseconds: 1), ProvidersSubject::class, 'benchCombined', $settings);

        self::assertSame($expected, $worker->iterations);
    }

    protected static function benchmarkWorker(): Worker
    {
        return self::$worker ?? parent::benchmarkWorker();
    }
}
