<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * A member created a task on a board. Identifiers only.
 */
final readonly class TaskCreated
{
    public function __construct(
        public string $taskId,
        public string $boardId,
        public string $member,
    ) {
    }
}
