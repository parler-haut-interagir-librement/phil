<?php

declare(strict_types=1);

namespace Phil\ReleaseNotes;

/**
 * What a note tells: something new, something better, or something fixed. Written `[new]`, `[improved]` or `[fixed]`
 * at the head of the note; a note without one is new.
 */
enum Category: string
{
    case New = 'new';
    case Improved = 'improved';
    case Fixed = 'fixed';
}
