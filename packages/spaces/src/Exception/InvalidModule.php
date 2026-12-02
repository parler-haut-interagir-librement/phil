<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use InvalidArgumentException;

/**
 * A module definition is refused: its name, label, kinds, dependencies, permissions, settings or tab.
 */
final class InvalidModule extends InvalidArgumentException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
