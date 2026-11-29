<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Exception;

use Throwable;
use UnexpectedValueException;

/**
 * A stored watch list that the codec refuses: not JSON, too large, of another version, with a missing, unknown or
 * invalid field.
 */
final class InvalidEncoding extends UnexpectedValueException implements WatchedWordsExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
