<?php

declare(strict_types=1);

namespace Phil\AdminNotes;

/**
 * Who reads a note.
 */
enum Scope: string
{
    /** The staff the access policy lets read the notes of the record. */
    case Staff = 'staff';

    /** Its author alone: a member's own memo on a record, such as another member's profile. */
    case Personal = 'personal';
}
