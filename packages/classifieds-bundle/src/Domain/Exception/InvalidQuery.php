<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A search, a page or a batch asks for something out of bounds.
 */
final class InvalidQuery extends InvalidArgumentException implements ClassifiedsException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
