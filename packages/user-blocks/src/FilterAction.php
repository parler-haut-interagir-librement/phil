<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

/**
 * What a keyword filter does to the content it matches: shows it behind a warning that names the filter, or hides it.
 * In the notifications, a hiding filter keeps the member from being notified; a warning filter does not.
 */
enum FilterAction: string
{
    case Warn = 'warn';
    case Hide = 'hide';
}
