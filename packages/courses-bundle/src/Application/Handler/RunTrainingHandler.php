<?php

declare(strict_types=1);

namespace Phil\CoursesBundle\Application\Handler;

use Phil\CoursesBundle\Application\Training\TrainingReport;
use Phil\CoursesBundle\Application\Training\TrainingRun;
use Throwable;

/**
 * Runs the mandatory training when the schedule, or the application, sends `RunTraining`. A notice that
 * could not be sent fails the message once the run is over, for Messenger to try again.
 */
final readonly class RunTrainingHandler
{
    public function __construct(
        private TrainingRun $run,
    ) {
    }

    /**
     * @throws Throwable what kept the first undelivered notice from being sent
     */
    public function __invoke(): TrainingReport
    {
        $report = $this->run->run();

        return $report->failure instanceof Throwable ? throw $report->failure : $report;
    }
}
