<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Domain\Exception;

use DomainException;
use Phil\Availability\Exception\AvailabilityException;

/**
 * A value the bundle does not keep.
 */
final class InvalidStoredValue extends DomainException implements AvailabilityException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
