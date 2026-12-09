<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Exception;

use RuntimeException;

/**
 * No note by that identifier that this member may read. A staff note asked for by someone the access policy refuses,
 * or a personal note asked for by anyone but its author, reads the same as no note at all: its existence is never told.
 */
final class NoteNotFound extends RuntimeException implements AdminNotesExceptionInterface
{
    public static function for(string $note): self
    {
        return new self(\sprintf('There is no note "%s" here.', $note));
    }
}
