<?php

declare(strict_types=1);

namespace Phil\Milestones;

use DateTimeImmutable;
use Phil\Milestones\Exception\InvalidMilestone;
use Phil\Milestones\Exception\InvalidUnlock;

/**
 * A goal: a counter and its milestones, from the lowest threshold to the highest. It holds no state: the application
 * passes the counter's value and the stored `Unlocks`, and stores the unlocks it gets back.
 */
final readonly class Goal
{
    /** The most milestones of a goal. */
    public const int MAX_MILESTONES = 200;

    /** @var list<Milestone> from the lowest threshold to the highest; milestones of one threshold in the order given */
    public array $milestones;

    /**
     * @param iterable<Milestone> $milestones in any order: the goal orders them by threshold
     *
     * @throws InvalidMilestone when the identifier is outside its bounds, when there is no milestone or more than the
     *                          limit, or when two milestones share an identifier
     */
    public function __construct(
        public string $id,
        public CounterKind $counter,
        iterable $milestones,
    ) {
        Milestone::checkId($id, 'A goal');

        $byId = [];

        foreach ($milestones as $milestone) {
            if (isset($byId[$milestone->id])) {
                throw InvalidMilestone::because(\sprintf('The goal "%s" holds the milestone "%s" twice.', $id, $milestone->id));
            }

            if (\count($byId) >= self::MAX_MILESTONES) {
                throw InvalidMilestone::because(\sprintf('A goal holds at most %d milestones.', self::MAX_MILESTONES));
            }

            $byId[$milestone->id] = $milestone;
        }

        if ([] === $byId) {
            throw InvalidMilestone::because(\sprintf('The goal "%s" holds no milestone.', $id));
        }

        // usort() keeps milestones of one threshold in the order given, and gives a list.
        usort($byId, static fn (Milestone $a, Milestone $b): int => $a->threshold <=> $b->threshold);
        $this->milestones = $byId;
    }

    public function has(string $milestoneId): bool
    {
        return $this->find($milestoneId) instanceof Milestone;
    }

    /**
     * @throws InvalidUnlock when the goal holds no such milestone
     */
    public function milestone(string $milestoneId): Milestone
    {
        return $this->find($milestoneId) ?? throw InvalidUnlock::because(\sprintf('The goal "%s" holds no milestone "%s".', $this->id, $milestoneId));
    }

    /**
     * Unlocks, at `$at`, every automatic milestone the counter at `$value` reaches and that is still locked. A closed
     * goal unlocks nothing, and a counter that went down locks nothing again.
     *
     * @throws InvalidMilestone when `$value` is negative
     */
    public function advance(int $value, Unlocks $unlocks, DateTimeImmutable $at): Advance
    {
        $this->checkValue($value);

        if ($unlocks->isClosed()) {
            return new Advance($unlocks);
        }

        $events = [];

        foreach ($this->milestones as $milestone) {
            if (Unlock::Automatic === $milestone->unlock && $milestone->isReachedAt($value) && !$unlocks->isUnlocked($milestone->id)) {
                $unlocks = $unlocks->with($milestone->id, $at);
                $events[] = new MilestoneUnlocked($this->id, $milestone->id, $at, false);
            }
        }

        return new Advance($unlocks, $events);
    }

    /**
     * Unlocks the milestone `$milestoneId` at `$at` by an administrator's decision, whether or not the counter reached
     * it and however it unlocks; a milestone already unlocked gives no event.
     *
     * @throws InvalidUnlock when the goal holds no such milestone, or is closed
     */
    public function unlock(string $milestoneId, Unlocks $unlocks, DateTimeImmutable $at): Advance
    {
        $milestone = $this->milestone($milestoneId);

        if ($unlocks->isUnlocked($milestone->id)) {
            return new Advance($unlocks);
        }

        return new Advance($unlocks->with($milestone->id, $at), [new MilestoneUnlocked($this->id, $milestone->id, $at, true)]);
    }

    /**
     * Where the goal stands with the counter at `$value`.
     *
     * @throws InvalidMilestone when `$value` is negative
     */
    public function progress(int $value, Unlocks $unlocks): Progress
    {
        $this->checkValue($value);

        return new Progress($this, $value, $unlocks);
    }

    private function find(string $milestoneId): ?Milestone
    {
        foreach ($this->milestones as $milestone) {
            if ($milestone->id === $milestoneId) {
                return $milestone;
            }
        }

        return null;
    }

    private function checkValue(int $value): void
    {
        if ($value < 0) {
            throw InvalidMilestone::because(\sprintf('A counter value is 0 or more; %d is not.', $value));
        }
    }
}
