<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Exception;

use InvalidArgumentException;

/**
 * A value given to the library is refused: a member, an identifier, an item, a title, a description, a note, a rank, an
 * item already on the list, or the owner named as a collaborator.
 */
final class InvalidCuratedList extends InvalidArgumentException implements CuratedListsExceptionInterface
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}
