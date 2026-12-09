<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * A member assigned a task to an assignee, who may be themself. Identifiers only.
 */
final readonly class TaskAssigned
{
    public function __construct(
        public string $taskId,
        public string $boardId,
        public string $assignee,
        public string $member,
    ) {
    }
}
