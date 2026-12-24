<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\PHPUnit;

use Phil\Bench\Measurement;
use Phil\Bench\PHPUnit\Budget;
use Phil\Bench\Series;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Budget::class)]
final class BudgetDocumentationTest extends TestCase
{
    /**
     * ProductListBench, which the example measures, counts its queries and is not in worker mode.
     */
    #[TestWith(['doc/benchmarks.md'])]
    #[TestWith(['doc/fr/benchmarks.md'])]
    public function testTheExampleLimitsOnlyWhatItsBenchmarkMeasures(string $page): void
    {
        $documentation = (string) file_get_contents(\dirname(__DIR__, 3).'/'.$page);

        self::assertSame(1, preg_match('/assertWithinBudget\(new Budget\((.+)\), ProductListBench::class/', $documentation, $example));
        self::assertGreaterThan(0, preg_match_all('/(\w+): /', $example[1], $limits));
        self::assertSame([], new Budget(...array_fill_keys($limits[1], 3))->excesses(new Series([new Measurement(1, 1, 0, 3)])));
    }
}
