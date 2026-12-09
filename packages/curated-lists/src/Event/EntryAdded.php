<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after a member put an item on a list, with identifiers only: the owner of an open list may be told of a contribution.
 */
final readonly class EntryAdded
{
    public function __construct(
        public string $list,
        public string $entry,
        public string $member,
    ) {
    }
}
