<?php

declare(strict_types=1);

namespace Phil\ReadingProgress;

/**
 * What one recorded position gives: the progress to store, and the events to dispatch, at most one of each kind, a
 * start before a completion.
 */
final readonly class ProgressUpdate
{
    /**
     * @param list<ReadingStarted|ReadingCompleted> $events
     */
    public function __construct(
        public Progress $progress,
        public array $events = [],
    ) {
    }
}
