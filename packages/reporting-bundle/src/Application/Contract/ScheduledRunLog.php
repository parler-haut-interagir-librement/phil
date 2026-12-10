<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Application\Contract;

use DateTimeImmutable;
use Phil\ReportingBundle\Domain\ValueObject\Period;

/**
 * The run each schedule last queued its report for — its period and the moment it was due —, so that a run delivered
 * twice — two workers, a message Messenger delivers again — queues its report once, while each run of a schedule more
 * frequent than its period queues its own. Only the last run of a schedule is kept.
 */
interface ScheduledRunLog
{
    /**
     * Notes the run as the schedule's last one, and says whether it was not already: whether to queue the report. A
     * run without a due moment, dispatched by hand, is told apart by its period alone.
     */
    public function claim(string $schedule, Period $period, ?DateTimeImmutable $dueAt = null): bool;

    /**
     * Forgets the run, whose report could not be queued, so that a retry queues it; another run is left alone.
     */
    public function release(string $schedule, Period $period, ?DateTimeImmutable $dueAt = null): void;
}
