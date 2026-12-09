<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * A member created a board for a team. Identifiers only.
 */
final readonly class BoardCreated
{
    public function __construct(
        public string $boardId,
        public string $team,
        public string $member,
    ) {
    }
}
