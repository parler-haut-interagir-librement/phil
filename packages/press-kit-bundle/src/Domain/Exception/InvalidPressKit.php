<?php

declare(strict_types=1);

namespace Phil\PressKitBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A press kit, or one of its parts, that cannot be kept: an empty or overlong text, an address that is not HTTPS, a
 * medium that is not a UUID, a duplicate key.
 */
final class InvalidPressKit extends InvalidArgumentException implements PressKitException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
