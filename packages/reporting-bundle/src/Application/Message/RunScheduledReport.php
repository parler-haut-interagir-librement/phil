<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Application\Message;

use DateTimeImmutable;

/**
 * The schedule of this name is due: its job is kept and queued as a `RunReport`. The moment it was due, which Symfony
 * Scheduler gives, tells two runs of a schedule apart within the same period; a run dispatched by hand has none.
 */
final readonly class RunScheduledReport
{
    public function __construct(
        public string $schedule,
        public ?DateTimeImmutable $dueAt = null,
    ) {
    }
}
