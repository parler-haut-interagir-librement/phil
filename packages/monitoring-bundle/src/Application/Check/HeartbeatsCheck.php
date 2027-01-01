<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application\Check;

use Override;
use Phil\MonitoringBundle\Application\Heartbeats;
use Phil\MonitoringBundle\Application\Summaries;
use Phil\MonitoringBundle\Domain\Contract\HealthCheck;
use Phil\MonitoringBundle\Domain\Status\HeartbeatState;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;

/**
 * The scheduled tasks as a check: degraded while one of them is late, or its last beat ahead of the clock, naming them,
 * since the site still answers.
 */
final readonly class HeartbeatsCheck implements HealthCheck
{
    public const string NAME = 'heartbeats';

    public function __construct(
        private Heartbeats $heartbeats,
        private Summaries $summaries = new Summaries(),
    ) {
    }

    #[Override]
    public function name(): string
    {
        return self::NAME;
    }

    #[Override]
    public function check(): CheckOutcome
    {
        $statuses = $this->heartbeats->statuses();
        $late = [];
        $ahead = [];

        foreach ($statuses as $status) {
            if (HeartbeatState::Late === $status->state) {
                $late[] = $status->task;
            }

            if ($status->aheadOfClock) {
                $ahead[] = $status->task;
            }
        }

        $summaries = [
            ...([] === $late ? [] : [$this->summaries->say('check.tasks_late', ['%tasks%' => implode(', ', $late)])]),
            ...([] === $ahead ? [] : [$this->summaries->say('check.tasks_ahead', ['%tasks%' => implode(', ', $ahead)])]),
        ];

        if ([] !== $summaries) {
            return CheckOutcome::degraded(implode(' ', $summaries));
        }

        return CheckOutcome::up($this->summaries->say('check.tasks_on_time', ['%count%' => \count($statuses)]));
    }
}
