<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use InvalidArgumentException;

/**
 * A stored space state cannot be read: not the JSON the codec writes, or beyond its bounds.
 */
final class InvalidSpaceState extends InvalidArgumentException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
