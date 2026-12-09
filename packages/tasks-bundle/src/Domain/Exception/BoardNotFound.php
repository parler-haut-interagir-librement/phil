<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Exception;

use RuntimeException;

/**
 * No board by that identifier, or none the member sees: both answer the same, so that a board of another team stays
 * unknown.
 */
final class BoardNotFound extends RuntimeException implements TasksExceptionInterface
{
    public static function of(string $id): self
    {
        return new self(\sprintf('No board "%s".', mb_scrub(mb_substr($id, 0, 40))));
    }
}
