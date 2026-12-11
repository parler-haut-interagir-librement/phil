<?php

declare(strict_types=1);

namespace Phil\AccountLifecycle;

/**
 * What a decision asks the runner to do.
 */
enum Action: string
{
    case None = 'none';
    case Warn = 'warn';
    case Remind = 'remind';
    case Deactivate = 'deactivate';
    case Erase = 'erase';
    case Reactivate = 'reactivate';
}
