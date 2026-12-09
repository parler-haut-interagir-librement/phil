<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Event;

/**
 * Dispatched after a member read the staff notes of a record, with identifiers only: the journal of who consulted the
 * notes on a person, which a privacy law may ask for. Reading only one's own personal notes dispatches nothing.
 */
final readonly class NotesViewed
{
    public function __construct(
        public string $member,
        public string $recordType,
        public string $recordId,
    ) {
    }
}
