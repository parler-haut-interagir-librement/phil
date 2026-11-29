<?php

declare(strict_types=1);

namespace Phil\Milestones;

/**
 * Where a goal stands with its counter at one value: what is reached, unlocked, awaiting an administrator, shown to
 * the public, and the next milestone. `Goal::progress()` builds it.
 */
final readonly class Progress
{
    /**
     * @internal built by `Goal::progress()`, which checks the value
     */
    public function __construct(
        public Goal $goal,
        public int $value,
        public Unlocks $unlocks,
    ) {
    }

    /**
     * @return list<Milestone> the milestones whose threshold the counter reaches, unlocked or not
     */
    public function reached(): array
    {
        return array_values(array_filter($this->goal->milestones, fn (Milestone $milestone): bool => $milestone->isReachedAt($this->value)));
    }

    /**
     * @return list<Milestone> the unlocked milestones, in the goal's order
     */
    public function unlocked(): array
    {
        return array_values(array_filter($this->goal->milestones, fn (Milestone $milestone): bool => $this->unlocks->isUnlocked($milestone->id)));
    }

    /**
     * @return list<Milestone> the milestones reached that unlock by administration and are still locked
     */
    public function awaitingApproval(): array
    {
        return array_values(array_filter(
            $this->goal->milestones,
            fn (Milestone $milestone): bool => Unlock::ByAdministration === $milestone->unlock
                && $milestone->isReachedAt($this->value)
                && !$this->unlocks->isUnlocked($milestone->id),
        ));
    }

    /**
     * @return list<Milestone> what the public sees: the published milestones, and the hidden ones once unlocked
     */
    public function visible(): array
    {
        return array_values(array_filter($this->goal->milestones, $this->isVisible(...)));
    }

    /**
     * The next milestone to show: the first published one the counter has not reached and that is still locked.
     */
    public function next(): ?Milestone
    {
        foreach ($this->goal->milestones as $milestone) {
            if (Visibility::Published === $milestone->visibility && !$milestone->isReachedAt($this->value) && !$this->unlocks->isUnlocked($milestone->id)) {
                return $milestone;
            }
        }

        return null;
    }

    /**
     * What the counter still needs to reach the next milestone, or null when there is none.
     */
    public function remaining(): ?int
    {
        $next = $this->next();

        return $next instanceof Milestone ? $next->threshold - $this->value : null;
    }

    /**
     * How far the counter is towards the next milestone, from 0 to 99, or null when there is none.
     */
    public function percentToNext(): ?int
    {
        return $this->next()?->percentAt($this->value);
    }

    /**
     * @return list<Milestone> the unlocked milestones whose reward holds now: all of them while the goal is open, the
     *                         ones whose reward is kept once it closed
     */
    public function rewards(): array
    {
        $closed = $this->unlocks->isClosed();

        return array_values(array_filter(
            $this->unlocked(),
            static fn (Milestone $milestone): bool => !$closed || RewardTerm::Kept === $milestone->rewardTerm,
        ));
    }

    /**
     * Whether every milestone of the goal is unlocked.
     */
    public function isComplete(): bool
    {
        return \count($this->unlocked()) === \count($this->goal->milestones);
    }

    private function isVisible(Milestone $milestone): bool
    {
        return Visibility::Published === $milestone->visibility || $this->unlocks->isUnlocked($milestone->id);
    }
}
