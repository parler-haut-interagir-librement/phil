<?php

declare(strict_types=1);

namespace Phil\Barcode\Exception;

use InvalidArgumentException;

/**
 * An option of a renderer, of a scanner reader or of a variable-measure layout is out of its range.
 */
final class InvalidOption extends InvalidArgumentException implements BarcodeException
{
    public static function of(string $name, string $expected, string $given): self
    {
        return new self(\sprintf('The %s must be %s; got %s.', $name, $expected, $given));
    }
}
