<?php

declare(strict_types=1);

namespace Phil\UserLists\Exception;

use OverflowException;

/**
 * A member keeps as many lists as the library keeps for one member, a list holds as many members as it may, or one call
 * names more members than it takes.
 */
final class ListLimitReached extends OverflowException implements UserListsExceptionInterface
{
    public static function lists(string $owner, int $limit): self
    {
        return new self(\sprintf('The member "%s" keeps %d lists, the most one member keeps: delete one first.', $owner, $limit));
    }

    public static function members(string $list, int $limit): self
    {
        return new self(\sprintf('The list "%s" would hold more than %d members, the most one list holds.', $list, $limit));
    }

    public static function batch(int $limit): self
    {
        return new self(\sprintf('One call adds %d members at most.', $limit));
    }
}
