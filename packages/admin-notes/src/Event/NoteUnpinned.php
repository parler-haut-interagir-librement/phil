<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Event;

/**
 * Dispatched after a member unpinned a note, with identifiers only.
 */
final readonly class NoteUnpinned
{
    public function __construct(
        public string $note,
        public string $recordType,
        public string $recordId,
        public string $scope,
        public string $member,
    ) {
    }
}
