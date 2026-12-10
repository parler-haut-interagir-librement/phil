<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Exception;

use Throwable;

/**
 * Every exception of the package: one `catch` takes them all. No message names a token, a key or a secret.
 */
interface SearchConsoleException extends Throwable
{
}
