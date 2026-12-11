<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Exception;

use InvalidArgumentException;
use Phil\Money\Currency;

/**
 * A rate that cannot be one, or that is applied to an amount or a rate of another currency: a mistake of the caller.
 */
final class InvalidRate extends InvalidArgumentException implements CurrencyDisplayException
{
    public static function notADecimal(string $rate): self
    {
        return new self(\sprintf('"%s" is not a decimal rate: digits with an optional "." are expected.', $rate));
    }

    public static function tooPrecise(string $rate, int $digits): self
    {
        return new self(\sprintf('"%s" counts more than %d digits before or after the point.', $rate, $digits));
    }

    public static function notPositive(): self
    {
        return new self('A rate is a positive ratio.');
    }

    public static function notIdentity(Currency $currency): self
    {
        return new self(\sprintf('A rate from %1$s to %1$s is 1.', $currency->code));
    }

    public static function doesNotApply(Currency $given, Currency $expected): self
    {
        return new self(\sprintf('The rate applies to %s, not to %s.', $expected->code, $given->code));
    }

    public static function notFrom(Currency $base, Currency $from): self
    {
        return new self(\sprintf('A reference quote goes from %s, not from %s.', $base->code, $from->code));
    }
}
