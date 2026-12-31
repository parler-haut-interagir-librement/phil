<?php

declare(strict_types=1);

namespace Phil\Availability\Exception;

use InvalidArgumentException;

/**
 * A feed of holidays, its state or its schedule defined with a value it cannot take.
 */
final class InvalidFeed extends InvalidArgumentException implements AvailabilityException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
