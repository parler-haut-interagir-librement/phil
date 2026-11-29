<?php

declare(strict_types=1);

namespace Phil\Milestones;

use DateTimeImmutable;

/**
 * A milestone just unlocked, for the application to announce, reward or record. It carries identifiers only: a
 * listener reads the goal, the milestone and its reward from the application's own storage.
 */
final readonly class MilestoneUnlocked
{
    public function __construct(
        public string $goalId,
        public string $milestoneId,
        public DateTimeImmutable $unlockedAt,
        public bool $byAdministration,
    ) {
    }
}
