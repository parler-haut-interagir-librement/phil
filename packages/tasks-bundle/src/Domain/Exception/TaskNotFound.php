<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Exception;

use RuntimeException;

/**
 * No task by that identifier, or none the member sees: both answer the same.
 */
final class TaskNotFound extends RuntimeException implements TasksExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No task "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
