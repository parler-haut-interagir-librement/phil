<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Application\Contract;

use Phil\ReportingBundle\Domain\ValueObject\Period;

/**
 * The period each schedule last queued its report for, so that a run delivered twice — two workers, a message
 * Messenger delivers again — queues the report of a period once. Only the last period of a schedule is kept.
 */
interface ScheduledRunLog
{
    /**
     * Notes the period as the schedule's last one, and says whether it was not already: whether to queue the report.
     */
    public function claim(string $schedule, Period $period): bool;

    /**
     * Forgets the period, a report that could not be queued, so that a retry queues it; another period is left alone.
     */
    public function release(string $schedule, Period $period): void;
}
