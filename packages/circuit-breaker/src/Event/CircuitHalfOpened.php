<?php

declare(strict_types=1);

namespace Phil\CircuitBreaker\Event;

use DateTimeImmutable;
use Phil\CircuitBreaker\CircuitKey;
use Phil\CircuitBreaker\CircuitState;

/**
 * The circuit's open duration elapsed: trial calls pass, which close it or open it again.
 */
final readonly class CircuitHalfOpened implements CircuitTransition
{
    public CircuitState $state;

    public function __construct(
        public CircuitKey $key,
        public CircuitState $previous,
        public DateTimeImmutable $at,
    ) {
        $this->state = CircuitState::HalfOpen;
    }
}
