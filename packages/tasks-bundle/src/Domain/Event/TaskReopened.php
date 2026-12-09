<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Event;

/**
 * A member opened a done task again. Identifiers only.
 */
final readonly class TaskReopened
{
    public function __construct(
        public string $taskId,
        public string $boardId,
        public string $member,
    ) {
    }
}
