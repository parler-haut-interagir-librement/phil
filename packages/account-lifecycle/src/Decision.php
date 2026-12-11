<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

use DateTimeImmutable;
use LogicException;

/**
 * What to do with an account now, and the state that follows.
 *
 * `state` is the state to save after a warning, a reminder or a deactivation, the state that ends on an erasure or a
 * reactivation, the state unchanged or with its next look moved when there is nothing to do, and null for an account
 * outside the lifecycle. `nextCheckAt` is
 * the next moment the account needs a look, null when nothing is planned. `reminder` is the index of the reminder in
 * the policy; missed reminders are skipped for the closest.
 */
final readonly class Decision
{
    public function __construct(
        public Action $action,
        public ?LifecycleState $state,
        public ?DateTimeImmutable $nextCheckAt,
        public ?int $reminder = null,
    ) {
    }

    /**
     * The state of a decision that acts on one: every action but None.
     */
    public function requireState(): LifecycleState
    {
        return $this->state ?? throw new LogicException(\sprintf('The decision "%s" carries no lifecycle state.', $this->action->value));
    }
}
