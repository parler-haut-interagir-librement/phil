<?php

declare(strict_types=1);

namespace Phil\SearchConsole\Exception;

use RuntimeException;
use Throwable;

/**
 * Google answered with something the package cannot read: no JSON, a body cut at the size limit, or a field missing or
 * of the wrong type.
 */
final class UnreadableAnswer extends RuntimeException implements SearchConsoleException
{
    public static function at(string $endpoint, string $why, ?Throwable $previous = null): self
    {
        return new self(\sprintf('The answer to %s cannot be read: %s.', $endpoint, $why), 0, $previous);
    }
}
