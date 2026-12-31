<?php

declare(strict_types=1);

namespace Phil\Availability\Exception;

use InvalidArgumentException;

/**
 * An absence defined with a value it cannot take.
 */
final class InvalidAbsence extends InvalidArgumentException implements AvailabilityException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
