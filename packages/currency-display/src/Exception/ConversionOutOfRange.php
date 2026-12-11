<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Exception;

use RangeException;

/**
 * A conversion or a chain of rates whose exact integer arithmetic leaves the native integer.
 */
final class ConversionOutOfRange extends RangeException implements CurrencyDisplayException
{
    public static function create(): self
    {
        return new self('The conversion leaves the range of a native integer.');
    }
}
