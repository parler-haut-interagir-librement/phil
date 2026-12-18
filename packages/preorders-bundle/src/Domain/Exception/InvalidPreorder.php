<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Exception;

use InvalidArgumentException;
use Phil\Ddd\Exception\DomainError;

/**
 * A value no release or pre-order may hold: a malformed key, a lock after the release, a line without quantity.
 */
final class InvalidPreorder extends InvalidArgumentException implements PreordersException, DomainError
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
