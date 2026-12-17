<?php

declare(strict_types=1);

namespace Phil\Shifts\Clearance;

/**
 * What a background check found, the only thing kept of it besides its date.
 */
enum CheckResult: string
{
    case Cleared = 'cleared';

    case NotCleared = 'not_cleared';
}
