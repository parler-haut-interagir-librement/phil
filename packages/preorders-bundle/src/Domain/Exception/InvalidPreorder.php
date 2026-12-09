<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value no release or pre-order may hold: a malformed key, a lock after the release, a line without quantity.
 */
final class InvalidPreorder extends InvalidArgumentException implements PreordersException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
