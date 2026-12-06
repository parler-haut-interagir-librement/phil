<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A moderator merged a thread into another; its opening became a reply there, its address leads there. Identifiers only.
 */
final readonly class ThreadsMerged
{
    public function __construct(
        public string $threadId,
        public string $intoThreadId,
        public string $by
    ) {
    }
}
