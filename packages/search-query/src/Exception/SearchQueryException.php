<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Exception;

use Throwable;

/**
 * Every exception of the library: one `catch` covers them all. Each is a mistake in the code that calls it: a typed
 * text never throws, whatever it holds.
 */
interface SearchQueryException extends Throwable
{
}
