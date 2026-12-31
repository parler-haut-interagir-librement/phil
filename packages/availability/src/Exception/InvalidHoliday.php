<?php

declare(strict_types=1);

namespace Phil\Availability\Exception;

use InvalidArgumentException;

/**
 * A holiday, a calendar of holidays or an event defined with a value it cannot take.
 */
final class InvalidHoliday extends InvalidArgumentException implements AvailabilityException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
