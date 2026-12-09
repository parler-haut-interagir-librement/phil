<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Exception;

use InvalidArgumentException;

/**
 * The text of a mark is empty, too long, not UTF-8, or holds a control character.
 */
final class InvalidMark extends InvalidArgumentException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
