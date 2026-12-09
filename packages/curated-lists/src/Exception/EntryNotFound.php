<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Exception;

use RuntimeException;

/**
 * No entry by that identifier on the list.
 */
final class EntryNotFound extends RuntimeException implements CuratedListsExceptionInterface
{
    public static function for(string $entry): self
    {
        return new self(\sprintf('There is no entry "%s" on this list.', $entry));
    }
}
