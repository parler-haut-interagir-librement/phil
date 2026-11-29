<?php

declare(strict_types=1);

namespace Phil\ReadingProgress;

use DateTimeImmutable;

/**
 * A reader reached the completion percent of a document, once, for a course step, a quest, a badge or a certificate to
 * count. It carries identifiers only: a listener reads the rest from the application's own storage.
 */
final readonly class ReadingCompleted
{
    public function __construct(
        public string $documentId,
        public string $readerId,
        public DateTimeImmutable $completedAt,
    ) {
    }
}
