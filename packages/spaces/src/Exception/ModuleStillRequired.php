<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use DomainException;

/**
 * The module cannot be disabled while another enabled module needs it.
 */
final class ModuleStillRequired extends DomainException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
