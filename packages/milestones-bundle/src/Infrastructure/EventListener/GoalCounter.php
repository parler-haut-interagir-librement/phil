<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Infrastructure\EventListener;

use Phil\MilestonesBundle\Application\Contract\CountsTowardGoalsInterface;
use Phil\MilestonesBundle\Application\Milestones;

/**
 * Counts the application's events toward the goals the configuration wires them to: each event of a wired class adds
 * what it says through `CountsTowardGoalsInterface`, or the `by` of its wiring. The bundle tags this listener for each
 * wired class, and only the exact class counts: a subclass is wired on its own.
 */
final readonly class GoalCounter
{
    /**
     * @param array<class-string, list<array{goal: string, by: int}>> $wiring the goals each event class counts toward
     */
    public function __construct(
        private Milestones $milestones,
        private array $wiring,
    ) {
    }

    public function __invoke(object $event): void
    {
        foreach ($this->wiring[$event::class] ?? [] as $wire) {
            $by = $event instanceof CountsTowardGoalsInterface ? $event->countTowardGoal($wire['goal']) : $wire['by'];

            if (0 !== $by) {
                $this->milestones->add($wire['goal'], $by);
            }
        }
    }
}
