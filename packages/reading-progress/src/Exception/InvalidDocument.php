<?php

declare(strict_types=1);

namespace Phil\ReadingProgress\Exception;

use InvalidArgumentException;

/**
 * A document the library refuses: an identifier, a block, a text or a size outside its bounds.
 */
final class InvalidDocument extends InvalidArgumentException implements ReadingProgressExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
