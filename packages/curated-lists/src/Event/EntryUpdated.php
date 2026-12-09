<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Event;

/**
 * Dispatched after a member changed the note of an entry or moved it, with identifiers only.
 */
final readonly class EntryUpdated
{
    public function __construct(
        public string $list,
        public string $entry,
        public string $member,
    ) {
    }
}
