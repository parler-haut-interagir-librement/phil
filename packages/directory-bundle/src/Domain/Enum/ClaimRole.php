<?php

declare(strict_types=1);

namespace Phil\DirectoryBundle\Domain\Enum;

/**
 * What an accepted claim makes of the person, as the administrator decides.
 */
enum ClaimRole: string
{
    case Editor = 'editor';
    case Owner = 'owner';
}
