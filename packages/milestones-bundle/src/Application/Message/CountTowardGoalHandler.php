<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Application\Message;

use Phil\MilestonesBundle\Application\Milestones;

/**
 * Counts what a `CountTowardGoal` message says; the bundle registers it with Messenger when Messenger is installed.
 */
final readonly class CountTowardGoalHandler
{
    public function __construct(
        private Milestones $milestones,
    ) {
    }

    public function __invoke(CountTowardGoal $message): void
    {
        $this->milestones->add($message->goalId, $message->by);
    }
}
