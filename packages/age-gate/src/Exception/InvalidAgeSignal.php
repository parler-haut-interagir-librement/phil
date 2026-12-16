<?php

declare(strict_types=1);

namespace Phil\AgeGate\Exception;

use InvalidArgumentException;

/**
 * A choice or a stored signal that cannot be read: the input of a visitor or of a store, never trusted.
 */
final class InvalidAgeSignal extends InvalidArgumentException implements AgeGateException
{
    public static function notOffered(): self
    {
        return new self('The answer is not one of the age brackets offered.');
    }

    public static function malformed(string $why): self
    {
        return new self(\sprintf('The stored age signal is malformed: %s.', $why));
    }
}
