<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Exception;

use RuntimeException;

/**
 * The member may see the list but not do this to it: add to a list they do not curate, change or remove an entry
 * someone else added, or reorder a list they do not curate. The message names no reason: a refusal never tells which
 * measure or setting lies behind it.
 */
final class ContributionRefused extends RuntimeException implements CuratedListsExceptionInterface
{
    public static function on(string $list): self
    {
        return new self(\sprintf('This cannot be done to the list "%s".', $list));
    }
}
