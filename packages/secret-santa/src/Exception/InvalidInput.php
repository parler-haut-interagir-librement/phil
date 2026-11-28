<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Exception;

use InvalidArgumentException;

/**
 * A value that the library never accepts: an empty or overlong identifier, a participant listed twice, fewer than two
 * or more participants than allowed, more rules than allowed, a draw that is not one gift per participant.
 */
final class InvalidInput extends InvalidArgumentException implements SecretSantaException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
