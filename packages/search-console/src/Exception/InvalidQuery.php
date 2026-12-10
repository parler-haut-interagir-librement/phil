<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Exception;

use InvalidArgumentException;

/**
 * A value refused before any request: a property, a range, a filter, a query or an address to inspect.
 */
final class InvalidQuery extends InvalidArgumentException implements SearchConsoleException
{
}
