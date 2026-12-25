<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Domain\Exception;

use LogicException;

/**
 * The configuration declares a category, a field or a notice the bundle cannot work with.
 */
final class InvalidCategory extends LogicException implements ClassifiedsException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
