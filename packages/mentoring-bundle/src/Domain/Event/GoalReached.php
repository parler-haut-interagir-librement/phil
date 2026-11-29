<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Event;

/**
 * A goal of a mentorship's agreement marked reached. It carries identifiers only: a listener reads the rest.
 */
final readonly class GoalReached
{
    /**
     * @param int $goal the goal's position in the agreement, from 0
     */
    public function __construct(
        public string $mentorshipId,
        public int $goal,
    ) {
    }
}
