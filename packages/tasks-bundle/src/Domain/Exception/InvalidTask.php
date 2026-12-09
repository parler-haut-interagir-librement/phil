<?php

declare(strict_types=1);

namespace Phil\TasksBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a member, a team, a name, a title, a column, a date, a rule, a bound.
 */
final class InvalidTask extends InvalidArgumentException implements TasksExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
