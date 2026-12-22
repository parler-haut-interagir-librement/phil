<?php

declare(strict_types=1);

namespace Phil\Bench\PHPUnit;

use Phil\Bench\Attribute\WorkerMode;
use Phil\Bench\Contract\CountsQueries;
use Phil\Bench\Exception\InvalidSetting;
use Phil\Bench\Report\Quantity;
use Phil\Bench\Series;

/**
 * The most one call of a subject may cost. Queries and memory hardly depend on the machine; a time does, so its budget
 * is several times what is measured, for the slowest machine that runs the tests.
 */
final readonly class Budget
{
    /**
     * @param float|null $queries        the SQL queries of a call; the benchmark implements CountsQueries
     * @param int|null   $peakMemory     the bytes in use at the peak, those of the framework and of the benchmark included
     * @param int|null   $retainedMemory the bytes a request leaves in the process; the subject is in worker mode
     */
    public function __construct(
        public ?float $queries = null,
        public ?int $peakMemory = null,
        public ?int $retainedMemory = null,
        public ?float $milliseconds = null,
    ) {
        $limits = ['queries' => $queries, 'peak memory' => $peakMemory, 'retained memory' => $retainedMemory, 'time' => $milliseconds];

        if (array_all($limits, static fn (int|float|null $limit): bool => null === $limit)) {
            throw new InvalidSetting('A budget limits something: queries, memory or time.');
        }

        foreach ($limits as $name => $limit) {
            InvalidSetting::unlessAtLeast(0, (float) $limit, 'A budget of '.$name);
        }
    }

    /**
     * @return list<string> what goes over the budget, or cannot be checked
     */
    public function excesses(Series $series): array
    {
        $excesses = [];

        if (null !== $this->queries && null === $series->queries()) {
            $excesses[] = 'its queries are not counted: the benchmark does not implement '.CountsQueries::class;
        }

        if (null !== $this->retainedMemory && null === $series->retainedMemory()) {
            $excesses[] = 'its retained memory is not measured: the subject has no attribute '.WorkerMode::class;
        }

        if (null !== $this->queries && $series->queries() > $this->queries) {
            $excesses[] = \sprintf('%s queries, for %s at most', round($series->queries(), 2), $this->queries);
        }

        if (null !== $this->peakMemory && $series->peakMemory() > $this->peakMemory) {
            $excesses[] = \sprintf('a peak of %s, for %s at most', Quantity::bytes($series->peakMemory()), Quantity::bytes($this->peakMemory));
        }

        if (null !== $this->retainedMemory && $series->retainedMemory() > $this->retainedMemory) {
            $excesses[] = \sprintf('%s retained by a request, for %s at most', Quantity::bytes($series->retainedMemory()), Quantity::bytes($this->retainedMemory));
        }

        if (null !== $this->milliseconds && $series->mode() > $this->milliseconds * 1e6) {
            $excesses[] = \sprintf('%s, for %s at most', Quantity::duration($series->mode()), Quantity::duration($this->milliseconds * 1e6));
        }

        return $excesses;
    }
}
