<?php

declare(strict_types=1);

namespace Phil\Money\Exception;

use InvalidArgumentException;

/**
 * A code that names no ISO 4217 currency the Unicode CLDR data knows.
 */
final class UnknownCurrency extends InvalidArgumentException implements MoneyException
{
    public static function code(string $code): self
    {
        return new self(\sprintf('"%s" is not a known ISO 4217 currency code.', $code));
    }

    public static function numericCode(string $numericCode): self
    {
        return new self(\sprintf('"%s" is not a known ISO 4217 numeric currency code.', $numericCode));
    }

    /**
     * @param list<string> $codes the former currencies, by alphabetic code
     */
    public static function formerNumericCode(string $numericCode, array $codes): self
    {
        return new self(\sprintf('"%s" named several former currencies (%s), none in use today.', $numericCode, implode(', ', $codes)));
    }
}
