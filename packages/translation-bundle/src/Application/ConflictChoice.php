<?php

declare(strict_types=1);

namespace Phil\TranslationBundle\Application;

/**
 * Which version of a target a person keeps, when an imported file and the site have different ones.
 */
enum ConflictChoice: string
{
    case Site = 'site';
    case File = 'file';
}
