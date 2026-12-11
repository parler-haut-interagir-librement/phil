<?php

declare(strict_types=1);

namespace Phil\Assessment\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * A document of the exchange format that cannot be read: not JSON, too large or too deep, of another format, or with
 * a field of the wrong shape. The message names the path of the field, never its value.
 */
final class InvalidDocument extends InvalidArgumentException implements AssessmentException
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }

    public static function at(string $path, string $reason): self
    {
        return new self(\sprintf('%s: %s', $path, $reason));
    }
}
