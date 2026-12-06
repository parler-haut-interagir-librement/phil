<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a key, a title, a text, a response, a bound.
 */
final class InvalidIdea extends InvalidArgumentException implements IdeasExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
