<?php

declare(strict_types=1);

namespace Phil\Money\Exception;

use InvalidArgumentException;

/**
 * A currency code that does not have the shape of one, so that a reader tells a garbled line from a currency it has
 * yet to identify, which `UnknownCurrency` reports.
 */
final class InvalidCurrencyCode extends InvalidArgumentException implements MoneyException
{
    public static function numeric(string $numericCode): self
    {
        return new self(\sprintf('"%s" is not an ISO 4217 numeric code: three digits are expected.', $numericCode));
    }
}
