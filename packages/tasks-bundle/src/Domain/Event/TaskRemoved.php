<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * A member removed a task. Identifiers only.
 */
final readonly class TaskRemoved
{
    public function __construct(
        public string $taskId,
        public string $boardId,
        public string $member,
    ) {
    }
}
