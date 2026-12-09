<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Exception;

use OverflowException;

/**
 * A record holds as many notes of one kind as the library keeps for it, or shows as many pinned notes as it may.
 */
final class NoteLimitReached extends OverflowException implements AdminNotesExceptionInterface
{
    public static function notes(string $record, int $limit): self
    {
        return new self(\sprintf('The record "%s" holds %d notes of this kind, the most one record holds: delete one first.', $record, $limit));
    }

    public static function pinned(string $record, int $limit): self
    {
        return new self(\sprintf('The record "%s" shows %d pinned notes of this kind, the most one record shows: unpin one first.', $record, $limit));
    }
}
