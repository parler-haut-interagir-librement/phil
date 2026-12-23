<?php

declare(strict_types=1);

namespace Phil\BulkActions\Exception;

use Phil\Ddd\Exception\DomainError;
use RuntimeException;

/**
 * Thrown by a run store when another worker or another request saved the run since it was read: nothing is written, and
 * the transaction around the save is rolled back.
 */
final class RunChanged extends RuntimeException implements BulkActionsException, DomainError
{
    public static function withId(string $id): self
    {
        return new self(\sprintf('The bulk run "%s" changed since it was read.', $id));
    }
}
