<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Exception;

use InvalidArgumentException;

/**
 * A rule, a level, a threshold, a blocking key or a limit out of its bounds.
 */
final class InvalidConfiguration extends InvalidArgumentException implements DuplicateDetectorExceptionInterface
{
    public static function because(string $why): self
    {
        return new self(ucfirst($why).'.');
    }

    /**
     * A number as a message shows it, NAN included, which PHP no longer turns into a string quietly.
     */
    public static function number(float $value): string
    {
        return is_nan($value) ? 'NAN' : (string) $value;
    }
}
