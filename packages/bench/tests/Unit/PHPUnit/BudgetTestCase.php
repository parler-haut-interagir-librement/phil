<?php

declare(strict_types=1);

namespace Phil\Bench\Tests\Unit\PHPUnit;

use Phil\Bench\PHPUnit\BenchmarkBudgets;
use PHPUnit\Framework\TestCase;

/**
 * A project may use the trait in the test case its own tests extend.
 */
abstract class BudgetTestCase extends TestCase
{
    use BenchmarkBudgets;
}
