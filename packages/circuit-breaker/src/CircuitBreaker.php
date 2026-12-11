<?php

declare(strict_types=1);

namespace Phil\CircuitBreaker;

use DateTimeImmutable;
use Phil\CircuitBreaker\Contract\CircuitOverride;
use Phil\CircuitBreaker\Contract\CircuitStateStore;
use Phil\CircuitBreaker\Event\CircuitClosed;
use Phil\CircuitBreaker\Event\CircuitHalfOpened;
use Phil\CircuitBreaker\Event\CircuitOpened;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * One circuit breaker, for one key: ask `isAvailable()` before the call, send the call to its fallback when
 * it answers `false`, and report the outcome with `record()` — its duration included, so that slow calls count —,
 * or with `recordSuccess()` or `recordFailure()` when it was not measured.
 *
 * A circuit forced open by its override is unavailable whatever its counters say, and records nothing: the
 * counters resume where they were when the override is lifted.
 *
 * With an event dispatcher, each change of state is dispatched once stored: `CircuitOpened`, `CircuitHalfOpened`,
 * `CircuitClosed`. An override forces nothing into the store, and dispatches nothing.
 */
final readonly class CircuitBreaker
{
    public function __construct(
        public CircuitKey $key,
        private CircuitPolicy $policy,
        private CircuitStateStore $store,
        private CircuitOverride $override,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
    ) {
    }

    public function isAvailable(): bool
    {
        if ($this->override->isForcedOpen($this->key)) {
            return false;
        }

        return $this->advance()->permitsCalls();
    }

    public function state(): CircuitState
    {
        if ($this->override->isForcedOpen($this->key)) {
            return CircuitState::Open;
        }

        return $this->advance()->state;
    }

    /**
     * Records how a call went, its duration counted against the policy's slowness threshold when it was measured.
     */
    public function record(CallOutcome $outcome): void
    {
        if ($this->override->isForcedOpen($this->key)) {
            return;
        }

        $now = $this->clock->now();
        $current = $this->load();
        // Split in two steps, stored once, so that an open circuit that turns half-open then closes on this very call
        // dispatches both changes.
        $advanced = $current->at($this->policy, $now);
        $recorded = $advanced->record($this->policy, $outcome, $now);
        $this->store->save($this->key, $recorded);
        $this->dispatch($current, $advanced, $now);
        $this->dispatch($advanced, $recorded, $now);
    }

    public function recordSuccess(): void
    {
        $this->record(CallOutcome::succeeded());
    }

    public function recordFailure(): void
    {
        $this->record(CallOutcome::failed());
    }

    /**
     * Applies the time-driven transitions and stores them only when they changed something.
     */
    private function advance(): CircuitSnapshot
    {
        $now = $this->clock->now();
        $current = $this->load();
        $advanced = $current->at($this->policy, $now);

        if ($advanced !== $current) {
            $this->store->save($this->key, $advanced);
            $this->dispatch($current, $advanced, $now);
        }

        return $advanced;
    }

    private function dispatch(CircuitSnapshot $before, CircuitSnapshot $after, DateTimeImmutable $now): void
    {
        if ($before->state === $after->state || !$this->events instanceof EventDispatcherInterface) {
            return;
        }

        $this->events->dispatch(match ($after->state) {
            CircuitState::Open => new CircuitOpened($this->key, $before->state, $now),
            CircuitState::HalfOpen => new CircuitHalfOpened($this->key, $before->state, $now),
            CircuitState::Closed => new CircuitClosed($this->key, $before->state, $now),
        });
    }

    private function load(): CircuitSnapshot
    {
        return $this->store->load($this->key) ?? CircuitSnapshot::closed($this->clock->now());
    }
}
