<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * A task is done: completed by a member, moved to a done column, or finished by its last assignee. Identifiers only.
 */
final readonly class TaskCompleted
{
    public function __construct(
        public string $taskId,
        public string $boardId,
        public string $member,
    ) {
    }
}
