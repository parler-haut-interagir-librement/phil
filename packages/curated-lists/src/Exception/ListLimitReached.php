<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Exception;

use OverflowException;

/**
 * A member owns as many lists as the library keeps for one member, a list holds as many entries as it may, or it has as
 * many collaborators as it may.
 */
final class ListLimitReached extends OverflowException implements CuratedListsExceptionInterface
{
    public static function lists(string $owner, int $limit): self
    {
        return new self(\sprintf('The member "%s" owns %d lists, the most one member owns: delete one first.', $owner, $limit));
    }

    public static function entries(string $list, int $limit): self
    {
        return new self(\sprintf('The list "%s" holds %d entries, the most one list holds.', $list, $limit));
    }

    public static function collaborators(string $list, int $limit): self
    {
        return new self(\sprintf('The list "%s" has %d collaborators and invited members, the most one list has.', $list, $limit));
    }
}
