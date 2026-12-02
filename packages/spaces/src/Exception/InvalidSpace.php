<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use InvalidArgumentException;

/**
 * An identifier, a role or a list given to the spaces is refused.
 */
final class InvalidSpace extends InvalidArgumentException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
