<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * A member moved a task to another column. Identifiers only.
 */
final readonly class TaskMoved
{
    public function __construct(
        public string $taskId,
        public string $boardId,
        public string $fromColumnId,
        public string $toColumnId,
        public string $member,
    ) {
    }
}
