<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Infrastructure\Monitoring;

use Override;
use Phil\MonitoringBundle\Domain\Contract\HealthCheck;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;
use Phil\NewsletterBundle\Domain\Contract\SendRunRepository;

/**
 * The health check `newsletter`: `degraded` while a send run is paused by the circuit breaker or by the check before
 * sending, which no queue shows since its messages are held. A run an operator paused is known, and nothing here takes a
 * site down. The answer, which monitors read, only counts the runs.
 */
final readonly class SendRunsHealthCheck implements HealthCheck
{
    public function __construct(
        private SendRunRepository $runs,
    ) {
    }

    #[Override]
    public function name(): string
    {
        return 'newsletter';
    }

    #[Override]
    public function check(): CheckOutcome
    {
        $paused = $this->runs->countPausedAutomatically();

        return 0 === $paused ? CheckOutcome::up() : CheckOutcome::degraded(\sprintf('Send runs paused automatically: %d.', $paused));
    }
}
