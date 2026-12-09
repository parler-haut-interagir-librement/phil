<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Exception;

use RuntimeException;

/**
 * The board has no column by that identifier.
 */
final class ColumnNotFound extends RuntimeException implements TasksExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('The board has no column "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
