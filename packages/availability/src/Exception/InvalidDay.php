<?php

declare(strict_types=1);

namespace Phil\Availability\Exception;

use InvalidArgumentException;

/**
 * A day that is not written as `Y-m-d`, or a span of days that ends before it starts.
 */
final class InvalidDay extends InvalidArgumentException implements AvailabilityException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
