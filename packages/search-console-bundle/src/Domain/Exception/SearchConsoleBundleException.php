<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Domain\Exception;

use Throwable;

/**
 * Every exception of the bundle itself; those of the reading come from phil/search-console.
 */
interface SearchConsoleBundleException extends Throwable
{
}
