<?php

declare(strict_types=1);

namespace Phil\Bench\Worker;

use Closure;
use Override;
use Phil\Bench\Attribute\WorkerMode;
use Phil\Bench\Contract\CountsQueries;
use Phil\Bench\Contract\Worker;
use Phil\Bench\Exception\InvalidBenchmark;
use Phil\Bench\Measurement;
use Phil\Bench\Variant;
use ReflectionClass;

/**
 * Loads and measures the benchmarks in the current process: what IsolatedWorker runs at the other end, and a way to step
 * through a benchmark with a debugger.
 */
final class InProcessWorker implements Worker
{
    #[Override]
    public function describe(string $file): array
    {
        return BenchmarkReader::read($file);
    }

    #[Override]
    public function measure(Variant $variant): Measurement
    {
        require_once $variant->file;

        if (!class_exists($variant->class) || !method_exists($variant->class, $variant->method)) {
            throw new InvalidBenchmark(\sprintf('%s is not in %s.', $variant->name(), $variant->file));
        }

        $class = new ReflectionClass($variant->class);
        $parameters = $this->parameters($class, $variant);
        $benchmark = $class->newInstance();
        $subject = $class->getMethod($variant->method)->getClosure($benchmark);

        foreach ($variant->beforeMethods as $before) {
            $class->getMethod($before)->invoke($benchmark, $parameters);
        }

        $counter = $benchmark instanceof CountsQueries ? $benchmark : null;
        $measurement = $variant->workerMode instanceof WorkerMode
            ? $this->serve(new WorkerRequests($subject, $parameters, $variant->workerMode, $benchmark), $variant, $counter)
            : $this->repeat($subject, $parameters, $variant, $counter);

        foreach ($variant->afterMethods as $after) {
            $class->getMethod($after)->invoke($benchmark, $parameters);
        }

        return $measurement;
    }

    /**
     * @param array<array-key, mixed> $parameters
     */
    private function repeat(Closure $subject, array $parameters, Variant $variant, ?CountsQueries $counter): Measurement
    {
        for ($revolution = 0; $revolution < $variant->warmup; ++$revolution) {
            $subject($parameters);
        }

        // The garbage and the peak of the preparation do not belong to the subject.
        gc_collect_cycles();
        $queries = $counter?->queryCount();
        memory_reset_peak_usage();
        $revolutions = $variant->revolutions;
        $start = hrtime(true);

        for ($revolution = 0; $revolution < $revolutions; ++$revolution) {
            $subject($parameters);
        }

        $nanoseconds = (int) (hrtime(true) - $start);
        $peakMemory = memory_get_peak_usage();

        return new Measurement($nanoseconds, $revolutions, $peakMemory, $this->sent($counter, $queries));
    }

    private function serve(WorkerRequests $requests, Variant $variant, ?CountsQueries $counter): Measurement
    {
        if ($variant->revolutions < $requests->tenants) {
            throw new InvalidBenchmark(\sprintf('%s measures %d requests for %d tenants: each needs one.', $variant->name(), $variant->revolutions, $requests->tenants));
        }

        // Each tenant fills its own caches.
        $requests->serve($variant->warmup * $requests->tenants);

        gc_collect_cycles();
        $queries = $counter?->queryCount();
        memory_reset_peak_usage();
        $memory = memory_get_usage();
        $nanoseconds = $requests->serve($variant->revolutions);
        $retainedMemory = memory_get_usage() - $memory;

        return new Measurement($nanoseconds, $variant->revolutions, memory_get_peak_usage(), $this->sent($counter, $queries), $retainedMemory);
    }

    private function sent(?CountsQueries $counter, ?int $before): ?int
    {
        return $counter instanceof CountsQueries ? $counter->queryCount() - (int) $before : null;
    }

    /**
     * @param ReflectionClass<object> $class
     *
     * @return array<array-key, mixed>
     */
    private function parameters(ReflectionClass $class, Variant $variant): array
    {
        $providers = BenchmarkReader::providers($class, $class->getMethod($variant->method));

        if ([] === $providers) {
            return [];
        }

        return ParameterSets::of($class, $providers)[$variant->set]
            ?? throw new InvalidBenchmark(\sprintf('The parameter set of %s is no longer provided: a provider gives the same names to every process.', $variant->name()));
    }
}
