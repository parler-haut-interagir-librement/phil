<?php

declare(strict_types=1);

namespace Phil\ProfilesBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a member, a name, a field, a link, a bound.
 */
final class InvalidProfile extends InvalidArgumentException implements ProfilesExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
