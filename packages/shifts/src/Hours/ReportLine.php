<?php

declare(strict_types=1);

namespace Phil\Shifts\Hours;

use DateTimeImmutable;

/**
 * A shift in a report of hours: the day it started on, as the zone's clock shows it — a shift from 22:00 to 02:00 and
 * its punches after midnight belong to the evening it started —, the minutes it counts, those punched when the
 * volunteer clocked in, the minutes served — punched, else those it counts — and those weighted.
 */
final readonly class ReportLine
{
    /**
     * @param string      $serviceDate    `YYYY-MM-DD`, in the report's zone
     * @param ?int        $punchedMinutes the minutes the punches cover, null without a punch
     * @param list<Punch> $punches        in the order they were clocked in
     */
    public function __construct(
        public string $shiftId,
        public string $title,
        public string $serviceDate,
        public DateTimeImmutable $startsAt,
        public DateTimeImmutable $endsAt,
        public int $scheduledMinutes,
        public ?int $punchedMinutes,
        public int $servedMinutes,
        public int $weightedMinutes,
        public array $punches,
    ) {
    }
}
