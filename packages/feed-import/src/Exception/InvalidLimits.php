<?php

declare(strict_types=1);

namespace Phil\FeedImport\Exception;

use InvalidArgumentException;

/**
 * A bound, a delay or a rule given outside the range the package accepts.
 */
final class InvalidLimits extends InvalidArgumentException implements FeedImportException
{
    public static function outOfRange(string $what, int $value, int $min, int $max): self
    {
        return new self(\sprintf('%s must be between %d and %d, %d given.', $what, $min, $max, $value));
    }
}
