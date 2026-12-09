<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Event;

use DateTimeImmutable;

/**
 * Dispatched after the retention deleted the notes last changed before a moment, with their count only.
 */
final readonly class NotesExpired
{
    public function __construct(
        public int $count,
        public DateTimeImmutable $before,
    ) {
    }
}
