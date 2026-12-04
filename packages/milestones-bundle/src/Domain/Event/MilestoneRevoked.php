<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Domain\Event;

/**
 * An unlock taken back, most often one given by mistake. An automatic milestone the counter still reaches unlocks
 * again at the goal's next change.
 */
final readonly class MilestoneRevoked
{
    public function __construct(
        public string $goalId,
        public string $milestoneId,
    ) {
    }
}
