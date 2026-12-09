<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Exception;

use RuntimeException;

/**
 * The member may not do what they asked to the notes of a record: write a staff note there, change a note they did not
 * write, delete or pin one. The message names no reason and no rule of the policy.
 */
final class NoteAccessDenied extends RuntimeException implements AdminNotesExceptionInterface
{
    public static function create(): self
    {
        return new self('You may not do this to the notes of this record.');
    }
}
