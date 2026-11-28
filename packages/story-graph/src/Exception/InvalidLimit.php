<?php

declare(strict_types=1);

namespace Phil\StoryGraph\Exception;

use InvalidArgumentException;

/**
 * A bound of `Limits` outside the range the library accepts.
 */
final class InvalidLimit extends InvalidArgumentException implements StoryGraphException
{
    public static function outOfRange(string $name, int $value, int $minimum, int $maximum): self
    {
        return new self(\sprintf('The limit "%s" is %d; it lies between %d and %d.', $name, $value, $minimum, $maximum));
    }
}
