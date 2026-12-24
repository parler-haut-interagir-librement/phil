<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value never accepted: an identifier, a list of participants or a text out of bounds.
 */
final class InvalidRequest extends InvalidArgumentException implements SecretSantaRefusal
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
