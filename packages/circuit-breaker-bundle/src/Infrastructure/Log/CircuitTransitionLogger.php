<?php

declare(strict_types=1);

namespace Phil\CircuitBreakerBundle\Infrastructure\Log;

use Phil\CircuitBreaker\CircuitState;
use Phil\CircuitBreaker\Event\CircuitTransition;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * One line of log per change of a circuit, on the `circuit_breaker` channel: a warning when it opens, since its calls
 * now go to their fallback, a notice when it turns half-open or closes.
 */
final readonly class CircuitTransitionLogger
{
    public function __construct(
        private LoggerInterface $logger = new NullLogger(),
    ) {
    }

    public function __invoke(CircuitTransition $transition): void
    {
        $context = ['circuit' => $transition->key->value, 'state' => $transition->state->value, 'previous' => $transition->previous->value];

        match ($transition->state) {
            CircuitState::Open => $this->logger->warning('The circuit "{circuit}" opened: its calls go to their fallback.', $context),
            CircuitState::HalfOpen => $this->logger->notice('The circuit "{circuit}" is half-open: trial calls pass.', $context),
            CircuitState::Closed => $this->logger->notice('The circuit "{circuit}" closed: its calls pass again.', $context),
        };
    }
}
