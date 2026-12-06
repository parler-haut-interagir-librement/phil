<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Exception;

use InvalidArgumentException;

/**
 * A value given to the package breaks its rules: a member, a target, a label, a note, a list name, a date, a bound.
 */
final class InvalidBookmark extends InvalidArgumentException implements BookmarksExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
