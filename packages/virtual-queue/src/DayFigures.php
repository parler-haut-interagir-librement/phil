<?php

declare(strict_types=1);

namespace Phil\VirtualQueue;

/**
 * What happened to the tickets that joined on one day: counts and waits, without a ticket or a visitor.
 */
final readonly class DayFigures
{
    /**
     * @param string   $day         the day the tickets joined, `YYYY-MM-DD`
     * @param int      $joined      the tickets given
     * @param int      $served      the tickets served
     * @param int      $missed      the tickets missed and not put back since
     * @param int      $left        the tickets that left the line
     * @param int      $missedCalls the calls nobody came to, those of the tickets put back since included
     * @param int      $stepsBack   the times a visitor stepped back in the line
     * @param int|null $averageWait the average wait in seconds, or null when no wait was measured
     * @param int|null $medianWait  the wait in seconds half of the tickets did not exceed, or null when no wait was
     *                              measured
     */
    public function __construct(
        public string $day,
        public int $joined,
        public int $served,
        public int $missed,
        public int $left,
        public int $missedCalls,
        public int $stepsBack,
        public ?int $averageWait,
        public ?int $medianWait,
    ) {
    }

    /**
     * The share of no-shows, from 0 to 1, among the tickets served or missed; null when there are none.
     */
    public function noShowShare(): ?float
    {
        $expected = $this->served + $this->missed;

        return 0 === $expected ? null : $this->missed / $expected;
    }
}
