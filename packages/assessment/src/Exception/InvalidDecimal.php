<?php

declare(strict_types=1);

namespace Phil\Assessment\Exception;

use InvalidArgumentException;

/**
 * A decimal that is not written as the library reads it, or an operation on decimals that would leave their bounds.
 */
final class InvalidDecimal extends InvalidArgumentException implements AssessmentException
{
    public static function notADecimal(string $text): self
    {
        return new self(\sprintf('"%s" is not a decimal of at most 9 digits before the point and 6 after it.', mb_substr($text, 0, 40)));
    }

    public static function overflow(): self
    {
        return new self('The result of the operation leaves the range of the decimals.');
    }

    public static function divisionByZero(): self
    {
        return new self('A decimal cannot be divided by zero.');
    }

    public static function places(int $places): self
    {
        return new self(\sprintf('A decimal is rounded to 0 to 6 places, not %d.', $places));
    }
}
