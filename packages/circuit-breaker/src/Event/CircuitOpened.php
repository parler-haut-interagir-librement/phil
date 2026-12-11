<?php

declare(strict_types=1);

namespace Phil\CircuitBreaker\Event;

use DateTimeImmutable;
use Phil\CircuitBreaker\CircuitKey;
use Phil\CircuitBreaker\CircuitState;

/**
 * The circuit opened: calls go to their fallback until its open duration elapses.
 */
final readonly class CircuitOpened implements CircuitTransition
{
    public CircuitState $state;

    public function __construct(
        public CircuitKey $key,
        public CircuitState $previous,
        public DateTimeImmutable $at,
    ) {
        $this->state = CircuitState::Open;
    }
}
