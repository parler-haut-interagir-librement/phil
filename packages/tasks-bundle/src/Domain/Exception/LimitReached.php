<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Exception;

use RuntimeException;

/**
 * A bound is reached: the boards of a team, the tasks of a board, or the work-in-progress limit of a column.
 */
final class LimitReached extends RuntimeException implements TasksExceptionInterface
{
    public static function boards(int $limit): self
    {
        return new self(\sprintf('A team keeps at most %d boards.', $limit));
    }

    public static function tasks(int $limit): self
    {
        return new self(\sprintf('A board holds at most %d tasks.', $limit));
    }

    public static function wip(string $column, int $limit): self
    {
        return new self(\sprintf('The column "%s" holds at most %d tasks in progress.', $column, $limit));
    }
}
