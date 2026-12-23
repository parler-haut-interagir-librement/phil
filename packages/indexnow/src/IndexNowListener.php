<?php

declare(strict_types=1);

namespace Phil\Indexnow;

use Phil\Publishing\PagePublished;
use Phil\Publishing\PageRetired;

/**
 * Queues the page of each `PagePublished` and `PageRetired` the application dispatches. It does not submit: the same
 * process flushes once its work is over, the request answered or the command run, so a burst of changes makes one
 * request.
 */
final readonly class IndexNowListener
{
    public function __construct(
        private IndexNow $indexNow,
    ) {
    }

    public function __invoke(PagePublished|PageRetired $event): void
    {
        $this->indexNow->queue($event);
    }
}
