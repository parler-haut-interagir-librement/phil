<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after a member took an entry off a list, with identifiers only. Forgetting a member or an item dispatches nothing.
 */
final readonly class EntryRemoved
{
    public function __construct(
        public string $list,
        public string $entry,
        public string $member,
    ) {
    }
}
