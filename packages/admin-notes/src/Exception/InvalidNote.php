<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Exception;

use InvalidArgumentException;

/**
 * A member, an identifier, a record, a body, a scope, a page size or an array the library refuses.
 */
final class InvalidNote extends InvalidArgumentException implements AdminNotesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
