<?php

declare(strict_types=1);

namespace Phil\UserLists\Exception;

use RuntimeException;

/**
 * No list by that identifier that this member may see or change. A private list of someone else reads the same as no
 * list at all: its existence is never told.
 */
final class ListNotFound extends RuntimeException implements UserListsExceptionInterface
{
    public static function for(string $list): self
    {
        return new self(\sprintf('There is no list "%s" here.', $list));
    }
}
