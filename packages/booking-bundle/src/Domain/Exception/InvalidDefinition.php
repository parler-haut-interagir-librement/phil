<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * An appointment type, a cancellation policy or a room plan defined with a value it cannot take.
 */
final class InvalidDefinition extends InvalidArgumentException implements BookingException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
