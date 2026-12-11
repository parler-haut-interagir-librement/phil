<?php

declare(strict_types=1);

namespace Phil\CircuitBreaker\Event;

use DateTimeImmutable;
use Phil\CircuitBreaker\CircuitKey;
use Phil\CircuitBreaker\CircuitState;

/**
 * A circuit changed state, dispatched by `CircuitBreaker` once the new state is stored: to log it, alert on it or
 * count it. Each process that makes the change dispatches it, so two processes racing on one circuit may both do.
 */
interface CircuitTransition
{
    public CircuitKey $key { get; }

    /** The state the circuit is in now. */
    public CircuitState $state { get; }

    /** The state it left. */
    public CircuitState $previous { get; }

    /** The instant of the change, by the breaker's clock. */
    public DateTimeImmutable $at { get; }
}
