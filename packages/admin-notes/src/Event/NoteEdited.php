<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Event;

/**
 * Dispatched after the author changed the body of a note, with identifiers only: an audit log records it.
 */
final readonly class NoteEdited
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
