<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application\Message;

/**
 * A count toward a goal, to send through Messenger when the counting may wait: the goal's identifier and how much it
 * adds, below 0 to take away. A message retried after a failure may count twice; recount with `Milestones::set()` when
 * the counter must match the application's records exactly.
 */
final readonly class CountTowardGoal
{
    public function __construct(
        public string $goalId,
        public int $by = 1,
    ) {
    }
}
