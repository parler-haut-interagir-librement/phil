<?php

declare(strict_types=1);

namespace Phil\Milestones;

/**
 * What a change of the counter or an administrator's unlock gives: the unlocks to store, and one event per milestone
 * it unlocked, in the goal's order.
 */
final readonly class Advance
{
    /**
     * @param list<MilestoneUnlocked> $events
     */
    public function __construct(
        public Unlocks $unlocks,
        public array $events = [],
    ) {
    }

    /**
     * Whether it unlocked at least one milestone, and so whether the unlocks need storing.
     */
    public function changed(): bool
    {
        return [] !== $this->events;
    }
}
