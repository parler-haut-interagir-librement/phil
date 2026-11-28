<?php

declare(strict_types=1);

namespace Phil\SpacedRepetition\Exception;

use Throwable;
use UnexpectedValueException;

/**
 * A stored card or review log that the codec refuses: not JSON, too large, of another version, with a missing, unknown
 * or out-of-bounds field.
 */
final class InvalidEncoding extends UnexpectedValueException implements SpacedRepetitionExceptionInterface
{
    public static function because(string $reason, ?Throwable $previous = null): self
    {
        return new self($reason, 0, $previous);
    }
}
