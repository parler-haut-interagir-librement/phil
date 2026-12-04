<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Domain\Event;

use DateTimeImmutable;

/**
 * A goal closed: none of its milestones unlocks any more, and the rewards of those that last until the close end.
 */
final readonly class GoalClosed
{
    public function __construct(
        public string $goalId,
        public DateTimeImmutable $closedAt,
    ) {
    }
}
