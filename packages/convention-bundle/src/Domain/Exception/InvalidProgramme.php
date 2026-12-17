<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A room, a slot, a session or a sign-up the programme cannot hold as given: an empty name, no table, fewer seats than
 * the minimum, a room or a slot still in use.
 */
final class InvalidProgramme extends InvalidArgumentException implements ConventionException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
