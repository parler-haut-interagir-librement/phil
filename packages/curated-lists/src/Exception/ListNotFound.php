<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Exception;

use RuntimeException;

/**
 * No list by that identifier that this member may see, or change as its owner. A private list the member does not
 * curate reads the same as no list at all: its existence is never told.
 */
final class ListNotFound extends RuntimeException implements CuratedListsExceptionInterface
{
    public static function for(string $list): self
    {
        return new self(\sprintf('There is no list "%s" here.', $list));
    }
}
