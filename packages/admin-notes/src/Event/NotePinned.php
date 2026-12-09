<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Event;

/**
 * Dispatched after a member pinned a note on top of its record, with identifiers only.
 */
final readonly class NotePinned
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
