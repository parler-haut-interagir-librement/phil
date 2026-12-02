<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a section, a title, a body, a member, a bound.
 */
final class InvalidQa extends InvalidArgumentException implements QaExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
