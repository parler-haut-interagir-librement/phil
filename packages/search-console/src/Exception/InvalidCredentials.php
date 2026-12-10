<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Exception;

use InvalidArgumentException;

/**
 * Credentials refused before any request: a service account key that is not one, or an OAuth client left incomplete.
 * The message says which field is wrong, never its value.
 */
final class InvalidCredentials extends InvalidArgumentException implements SearchConsoleException
{
}
