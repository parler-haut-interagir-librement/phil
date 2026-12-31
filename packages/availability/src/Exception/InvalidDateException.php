<?php

declare(strict_types=1);

namespace Phil\Availability\Exception;

use InvalidArgumentException;

/**
 * The hours of a day defined with a value they cannot take.
 */
final class InvalidDateException extends InvalidArgumentException implements AvailabilityException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
