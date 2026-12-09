<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Infrastructure\Messenger;

use Phil\ReportingBundle\Application\Contract\ScheduledRunLog;
use Phil\ReportingBundle\Application\Message\RunScheduledReport;
use Phil\ReportingBundle\Application\Report\Schedules;
use Throwable;

/**
 * Queues the job of a due schedule, over its period at this moment. With a run log, the job of a period is queued
 * once, however many times the run is delivered: a run whose period the schedule already queued does nothing, and a
 * job that could not be queued releases its period for the retry.
 */
final readonly class RunScheduledReportHandler
{
    public function __construct(
        private Schedules $schedules,
        private ReportQueue $queue,
        private ?ScheduledRunLog $runs = null,
    ) {
    }

    public function __invoke(RunScheduledReport $message): void
    {
        $job = $this->schedules->job($message->schedule);
        $period = $job->request->period;

        if ($this->runs instanceof ScheduledRunLog && !$this->runs->claim($message->schedule, $period)) {
            return;
        }

        try {
            $this->queue->queue($job);
        } catch (Throwable $throwable) {
            $this->runs?->release($message->schedule, $period);

            throw $throwable;
        }
    }
}
