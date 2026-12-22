<?php

declare(strict_types=1);

namespace Phil\Bench;

use Phil\Bench\Exception\InvalidSetting;

/**
 * One iteration: the time its revolutions took together, the peak of the memory while they ran, and what they counted.
 */
final readonly class Measurement
{
    /**
     * @param int|null $queries        the SQL queries of the revolutions together, for a benchmark that counts them
     * @param int|null $retainedMemory the bytes still held after the last request, over those held before the first, in
     *                                 worker mode; negative when the requests freed some
     */
    public function __construct(
        public int $nanoseconds,
        public int $revolutions,
        public int $peakMemory,
        public ?int $queries = null,
        public ?int $retainedMemory = null,
    ) {
        InvalidSetting::unlessAtLeast(0, $nanoseconds, 'A measured time');
        InvalidSetting::unlessAtLeast(1, $revolutions, 'A number of revolutions');
        InvalidSetting::unlessAtLeast(0, $peakMemory, 'A peak of memory');
        InvalidSetting::unlessAtLeast(0, (int) $queries, 'A number of queries');
    }

    public function nanosecondsPerRevolution(): float
    {
        return $this->nanoseconds / $this->revolutions;
    }

    public function queriesPerRevolution(): ?float
    {
        return null === $this->queries ? null : $this->queries / $this->revolutions;
    }

    public function retainedMemoryPerRevolution(): ?float
    {
        return null === $this->retainedMemory ? null : $this->retainedMemory / $this->revolutions;
    }
}
