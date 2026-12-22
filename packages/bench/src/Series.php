<?php

declare(strict_types=1);

namespace Phil\Bench;

use Phil\Bench\Exception\InvalidSetting;

/**
 * The iterations of one variant, in the order they were measured.
 */
final readonly class Series
{
    /** @var non-empty-list<Measurement> */
    public array $measurements;

    /**
     * @param list<Measurement> $measurements
     */
    public function __construct(array $measurements)
    {
        if ([] === $measurements) {
            throw new InvalidSetting('A series holds at least one measurement.');
        }

        $this->measurements = $measurements;
    }

    /**
     * @return non-empty-list<float> the nanoseconds of one revolution, for each iteration
     */
    public function times(): array
    {
        return array_map(static fn (Measurement $measurement): float => $measurement->nanosecondsPerRevolution(), $this->measurements);
    }

    public function mode(): float
    {
        return Statistics::mode($this->times());
    }

    public function mean(): float
    {
        return Statistics::mean($this->times());
    }

    /**
     * The standard deviation of the times, in percent of their mean.
     */
    public function relativeDeviation(): float
    {
        return Statistics::relativeDeviation($this->times());
    }

    public function peakMemory(): int
    {
        return max(array_map(static fn (Measurement $measurement): int => $measurement->peakMemory, $this->measurements));
    }

    /**
     * The most SQL queries one call sent, on average over an iteration; null when the benchmark does not count them.
     */
    public function queries(): ?float
    {
        return $this->highest(array_map(static fn (Measurement $measurement): ?float => $measurement->queriesPerRevolution(), $this->measurements));
    }

    /**
     * The most bytes one request left in the process, on average over an iteration; null outside of the worker mode.
     */
    public function retainedMemory(): ?float
    {
        return $this->highest(array_map(static fn (Measurement $measurement): ?float => $measurement->retainedMemoryPerRevolution(), $this->measurements));
    }

    /**
     * @param list<float|null> $values
     */
    private function highest(array $values): ?float
    {
        $known = array_filter($values, is_float(...));

        return [] === $known ? null : max($known);
    }
}
