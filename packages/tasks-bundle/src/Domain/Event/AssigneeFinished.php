<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * An assignee finished their share of a task: each assignee of a shared task has their own. Identifiers only.
 */
final readonly class AssigneeFinished
{
    public function __construct(
        public string $taskId,
        public string $boardId,
        public string $assignee,
    ) {
    }
}
