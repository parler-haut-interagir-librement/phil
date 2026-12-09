<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Event;

/**
 * Dispatched after a member wrote a note, with identifiers only: an audit log records it, a bundle tells the colleagues it mentions.
 */
final readonly class NoteAdded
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
