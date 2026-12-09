<?php

declare(strict_types=1);

namespace Phil\UserLists\Exception;

use InvalidArgumentException;

/**
 * A value given to the library is refused: a member, a list identifier, a title, a description, or a member the owner
 * tried to put on their own list.
 */
final class InvalidUserList extends InvalidArgumentException implements UserListsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
