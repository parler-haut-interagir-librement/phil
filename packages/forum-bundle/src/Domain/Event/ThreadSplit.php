<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A moderator split replies off a thread into a new one, opened by the earliest of them. Identifiers only.
 */
final readonly class ThreadSplit
{
    public function __construct(
        public string $threadId,
        public string $newThreadId,
        public string $by
    ) {
    }
}
