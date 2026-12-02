<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use InvalidArgumentException;

/**
 * A setting value is refused: unknown to the module, of the wrong type, or out of its bounds.
 */
final class InvalidSetting extends InvalidArgumentException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
