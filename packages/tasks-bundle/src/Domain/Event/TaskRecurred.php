<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * A repeating task was done, and its next occurrence was created. Identifiers only.
 */
final readonly class TaskRecurred
{
    public function __construct(
        public string $taskId,
        public string $nextTaskId,
        public string $boardId,
    ) {
    }
}
