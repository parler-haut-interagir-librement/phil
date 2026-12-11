<?php

declare(strict_types=1);

namespace Phil\CircuitBreaker\Event;

use DateTimeImmutable;
use Phil\CircuitBreaker\CircuitKey;
use Phil\CircuitBreaker\CircuitState;

/**
 * Enough trial calls succeeded: the circuit is closed, and calls pass again.
 */
final readonly class CircuitClosed implements CircuitTransition
{
    public CircuitState $state;

    public function __construct(
        public CircuitKey $key,
        public CircuitState $previous,
        public DateTimeImmutable $at,
    ) {
        $this->state = CircuitState::Closed;
    }
}
