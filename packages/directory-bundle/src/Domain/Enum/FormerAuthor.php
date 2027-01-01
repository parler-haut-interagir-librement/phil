<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Enum;

/**
 * What becomes of the author of a listing when it is given to another, as the administrator decides.
 */
enum FormerAuthor: string
{
    case Editor = 'editor';
    case Removed = 'removed';
}
