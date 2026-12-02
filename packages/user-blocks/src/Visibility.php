<?php

declare(strict_types=1);

namespace Phil\UserBlocks;

/**
 * How a member sees a piece of content: as it is, behind a warning, or hidden.
 */
enum Visibility: string
{
    case Show = 'show';
    case Warn = 'warn';
    case Hide = 'hide';
}
