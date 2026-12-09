<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * A member took an assignee off a task. Identifiers only.
 */
final readonly class TaskUnassigned
{
    public function __construct(
        public string $taskId,
        public string $boardId,
        public string $assignee,
        public string $member,
    ) {
    }
}
