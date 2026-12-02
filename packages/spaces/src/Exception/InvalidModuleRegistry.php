<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use InvalidArgumentException;

/**
 * A set of module definitions is refused as a whole: a name twice, a dependency missing, a cycle, or too many modules.
 */
final class InvalidModuleRegistry extends InvalidArgumentException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
