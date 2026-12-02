<?php

declare(strict_types=1);

namespace Phil\Spaces\Exception;

use DomainException;

/**
 * The registry has no module, permission or tab by that name.
 */
final class UnknownModule extends DomainException implements SpacesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
