<?php

declare(strict_types=1);

namespace Phil\Bench\PHPUnit;

use Composer\Autoload\ClassLoader;
use Phil\Bench\BenchmarkRunner;
use Phil\Bench\Contract\Worker;
use Phil\Bench\Failure;
use Phil\Bench\RunSettings;
use Phil\Bench\Variant;
use Phil\Bench\Worker\IsolatedWorker;
use PHPUnit\Framework\Assert;
use ReflectionClass;

/**
 * Checks, in a test case of PHPUnit, that the subjects of a benchmark stay within a budget.
 *
 * @phpstan-require-extends Assert
 */
trait BenchmarkBudgets
{
    /**
     * Measures every parameter set of the subject, in processes of their own.
     *
     * @param class-string     $benchmark
     * @param RunSettings|null $settings  what the run replaces in the attributes; one iteration by default,
     *                                    enough for counts and memory
     */
    protected static function assertWithinBudget(Budget $budget, string $benchmark, string $subject, ?RunSettings $settings = null): void
    {
        $settings ??= new RunSettings(iterations: 1);
        $worker = static::benchmarkWorker();
        $variants = array_filter($worker->describe((string) new ReflectionClass($benchmark)->getFileName()), static fn (Variant $variant): bool => $variant->class === $benchmark && $variant->method === $subject);

        Assert::assertNotSame([], $variants, \sprintf('%s has no subject %s().', $benchmark, $subject));

        foreach ($variants as $variant) {
            $outcome = new BenchmarkRunner($worker)->measure($settings->applyTo($variant), $settings);

            $excesses = $outcome instanceof Failure ? [$outcome->message] : $budget->excesses($outcome->series);

            Assert::assertSame([], $excesses, \sprintf('%s is over its budget: %s.', $variant->name(), implode('; ', $excesses)));
        }
    }

    /**
     * Override it to give the processes php.ini settings, or another bootstrap than the autoloader of the tests.
     */
    protected static function benchmarkWorker(): Worker
    {
        return new IsolatedWorker(\dirname((string) new ReflectionClass(ClassLoader::class)->getFileName(), 2).'/autoload.php');
    }
}
