<?php

declare(strict_types=1);

namespace Phil\ContactSync\Exception;

use Throwable;

/**
 * What every exception of the package implements, so that an application catches them all at once.
 */
interface ContactSyncException extends Throwable
{
}
