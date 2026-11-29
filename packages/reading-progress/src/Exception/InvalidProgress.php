<?php

declare(strict_types=1);

namespace Phil\ReadingProgress\Exception;

use InvalidArgumentException;
use Throwable;

/**
 * Progress the library refuses: an identifier or a completion percent outside its bounds, or a stored text that does
 * not read back.
 */
final class InvalidProgress extends InvalidArgumentException implements ReadingProgressExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, previous: $previous);
    }
}
