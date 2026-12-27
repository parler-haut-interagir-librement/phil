<?php

declare(strict_types=1);

namespace Phil\SearchQuery\Exception;

use InvalidArgumentException;

/**
 * A bound of the parser outside the range the library accepts.
 */
final class InvalidLimits extends InvalidArgumentException implements SearchQueryException
{
    public static function outOfRange(string $what, int $value, int $max): self
    {
        return new self(\sprintf('%s are 1 to %d, %d given.', $what, $max, $value));
    }
}
