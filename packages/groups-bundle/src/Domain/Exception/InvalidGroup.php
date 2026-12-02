<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a slug, a name, a member, a rule, a bound.
 */
final class InvalidGroup extends InvalidArgumentException implements GroupsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
