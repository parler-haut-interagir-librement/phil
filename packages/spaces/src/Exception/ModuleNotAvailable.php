<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use DomainException;

/**
 * The module does not apply to this kind of space.
 */
final class ModuleNotAvailable extends DomainException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
