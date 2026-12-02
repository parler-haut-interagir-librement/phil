<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use DomainException;

/**
 * The module needs another module that the space has not enabled.
 */
final class ModuleDependencyMissing extends DomainException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
