<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application\Check;

use Override;
use Phil\MonitoringBundle\Application\Contract\QueueWaitReader;
use Phil\MonitoringBundle\Application\Queue\QueueWait;
use Phil\MonitoringBundle\Application\Summaries;
use Phil\MonitoringBundle\Domain\Contract\HealthCheck;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;

/**
 * A Messenger transport whose due messages wait: degraded when the most overdue is late by more than its threshold, or
 * the oldest was sent longer ago than its own. A single message waiting is enough, which a count of the messages would
 * let pass.
 */
final readonly class QueueWaitCheck implements HealthCheck
{
    public function __construct(
        private QueueWaitReader $reader,
        private string $name,
        private ?int $maxDelay = null,
        private ?int $maxAge = null,
        private Summaries $summaries = new Summaries(),
    ) {
    }

    #[Override]
    public function name(): string
    {
        return $this->name;
    }

    #[Override]
    public function check(): CheckOutcome
    {
        $wait = $this->reader->wait();

        if (!$wait instanceof QueueWait) {
            return CheckOutcome::up($this->summaries->say('check.wait_none'));
        }

        $tooOld = $this->excess($wait->oldestAge, $this->maxAge);
        $tooLate = $this->excess($wait->longestDelay, $this->maxDelay);
        $summary = $this->summaries->say('check.wait', ['%age%' => $wait->oldestAge, '%too_old%' => $tooOld, '%delay%' => $wait->longestDelay, '%too_late%' => $tooLate]);

        return '' === $tooOld && '' === $tooLate ? CheckOutcome::up($summary) : CheckOutcome::degraded($summary);
    }

    /**
     * What the summary says of a duration over its threshold; empty when it is not.
     */
    private function excess(int $seconds, ?int $threshold): string
    {
        return null !== $threshold && $seconds > $threshold ? $this->summaries->say('check.wait_over', ['%threshold%' => $threshold]) : '';
    }
}
