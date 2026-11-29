<?php

declare(strict_types=1);

namespace Phil\ReadingProgress\Exception;

use InvalidArgumentException;

/**
 * A position the library refuses: a block identifier, an offset or a quote outside its bounds, or a block the document
 * does not hold.
 */
final class InvalidPosition extends InvalidArgumentException implements ReadingProgressExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
