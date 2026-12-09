<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Application;

use Phil\TasksBundle\Domain\Model\Board;
use Phil\TasksBundle\Domain\Model\Task;
use Phil\TasksBundle\Domain\ValueObject\Column;

/**
 * A board as its page shows it: its columns in order, each with its tasks from the top, and whether it is at its
 * work-in-progress limit.
 */
final readonly class BoardView
{
    /**
     * @param array<string, list<Task>> $tasks the tasks of each column, by column identifier
     */
    public function __construct(
        public Board $board,
        private array $tasks,
    ) {
    }

    /**
     * @return list<Task>
     */
    public function tasks(Column $column): array
    {
        return $this->tasks[$column->id] ?? [];
    }

    /** Whether the column takes no more task: it holds as many as its limit, or more. */
    public function isFull(Column $column): bool
    {
        return null !== $column->wipLimit && \count($this->tasks($column)) >= $column->wipLimit;
    }
}
