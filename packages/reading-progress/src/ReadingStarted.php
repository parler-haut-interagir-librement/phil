<?php

declare(strict_types=1);

namespace Phil\ReadingProgress;

use DateTimeImmutable;

/**
 * A reader's first recorded position in a document, for a quest, a badge or a dashboard to count. It carries
 * identifiers only: a listener reads the rest from the application's own storage.
 */
final readonly class ReadingStarted
{
    public function __construct(
        public string $documentId,
        public string $readerId,
        public DateTimeImmutable $startedAt,
    ) {
    }
}
