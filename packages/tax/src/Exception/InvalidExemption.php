<?php

declare(strict_types=1);

namespace Phil\Tax\Exception;

use InvalidArgumentException;

/**
 * An exemption that cannot be one: a number no proof bears, no tax lifted, or a period that ends before it begins.
 */
final class InvalidExemption extends InvalidArgumentException implements TaxException
{
    public static function number(string $number): self
    {
        return new self(\sprintf('"%s" is not the number of a proof: 1 to 64 letters, digits or "-", spaces aside.', $number));
    }

    public static function noCode(): self
    {
        return new self('An exemption lifts at least one tax, named by its code.');
    }

    public static function period(): self
    {
        return new self('An exemption ends after it begins.');
    }
}
