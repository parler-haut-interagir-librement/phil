<?php

declare(strict_types=1);

namespace Phil\CircuitBreakerBundle\Infrastructure\Monitoring;

use Override;
use Phil\CircuitBreaker\CircuitBreakers;
use Phil\CircuitBreaker\CircuitState;
use Phil\MonitoringBundle\Domain\Contract\HealthCheck;
use Phil\MonitoringBundle\Domain\ValueObject\CheckOutcome;

/**
 * The circuits, for `phil/monitoring-bundle`: degraded while one is open or half-open, naming them — the site still
 * answers, but those calls go to their fallback —, so that a fallback that runs for days is seen and alerted on by the
 * thresholds of incidents. Never down: a circuit opens precisely so that the site keeps working without its third party.
 */
final readonly class CircuitsHealthCheck implements HealthCheck
{
    public function __construct(
        private CircuitBreakers $breakers,
        private string $name = 'circuits',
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
        $byState = [CircuitState::Open->value => [], CircuitState::HalfOpen->value => []];

        foreach ($this->breakers->keys() as $key) {
            $state = $this->breakers->get($key)->state();

            if (CircuitState::Closed !== $state) {
                $byState[$state->value][] = $key->value;
            }
        }

        $open = $byState[CircuitState::Open->value];
        $halfOpen = $byState[CircuitState::HalfOpen->value];

        if ([] === $open && [] === $halfOpen) {
            return CheckOutcome::up(\sprintf('%d closed.', \count($this->breakers->keys())));
        }

        $parts = [];

        if ([] !== $open) {
            $parts[] = 'Open: '.implode(', ', $open).'.';
        }

        if ([] !== $halfOpen) {
            $parts[] = 'Half-open: '.implode(', ', $halfOpen).'.';
        }

        return CheckOutcome::degraded(implode(' ', $parts));
    }
}
