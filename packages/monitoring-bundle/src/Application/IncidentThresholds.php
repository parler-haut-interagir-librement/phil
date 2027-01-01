<?php

declare(strict_types=1);

namespace Phil\MonitoringBundle\Application;

use DateTimeImmutable;
use Phil\MonitoringBundle\Domain\Contract\CheckStreakStore;
use Phil\MonitoringBundle\Domain\Exception\InvalidValue;
use Phil\MonitoringBundle\Domain\Status\HealthStatus;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;
use Phil\MonitoringBundle\Domain\ValueObject\CheckResult;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Confirms a check down only after `$failures` rounds down in a row, and up again only after `$successes` rounds that
 * are not: a check down before its threshold is reported degraded, "Failing, 1 of 3", and a check back during its
 * incident is reported down, "Recovering, 1 of 2", with the moment the incident opened. A degraded round counts as a
 * success: only down opens an incident.
 *
 * Every round counts, whoever runs it — the readiness endpoint, the detailed view, the command: the thresholds are
 * rounds, not minutes. Two rounds at the same moment may count as one, the second writing over the first. A store
 * that fails is logged, and the round reported as it ran.
 */
final readonly class IncidentThresholds
{
    public function __construct(
        private CheckStreakStore $store,
        private int $failures = 1,
        private int $successes = 1,
        private ?LoggerInterface $logger = null,
        private Summaries $summaries = new Summaries(),
    ) {
        if ($failures < 1 || $successes < 1) {
            throw InvalidValue::because('An incident opens and closes after one round at least.');
        }
    }

    public function confirm(CheckResult $result, DateTimeImmutable $checkedAt): CheckResult
    {
        $failed = HealthStatus::Down === $result->status();

        try {
            $streak = $this->store->streak($result->name)->after($failed, $checkedAt, $this->failures, $this->successes);
            $this->store->save($result->name, $streak);
        } catch (Throwable $throwable) {
            $this->logger?->error('The streak of the health check {check} could not be kept.', ['check' => $result->name, 'exception' => $throwable]);

            return $result;
        }

        $outcome = match (true) {
            $streak->incidentSince instanceof DateTimeImmutable && !$failed => CheckOutcome::down($this->counted('incident.recovering', $streak->successes, $this->successes, $result->outcome->summary)),
            !$streak->incidentSince instanceof DateTimeImmutable && $failed => CheckOutcome::degraded($this->counted('incident.failing', $streak->failures, $this->failures, $result->outcome->summary)),
            default => $result->outcome,
        };

        return new CheckResult($result->name, $outcome, $result->durationMilliseconds, $streak->incidentSince);
    }

    private function counted(string $key, int $count, int $threshold, string $summary): string
    {
        $state = $this->summaries->say($key, ['%count%' => $count, '%threshold%' => $threshold]);

        return '' === $summary ? $state : $this->summaries->say('incident.with_summary', ['%state%' => $state, '%summary%' => $summary]);
    }
}
