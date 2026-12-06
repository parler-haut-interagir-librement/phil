<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A member started a thread in a forum. Identifiers only.
 */
final readonly class ThreadStarted
{
    public function __construct(
        public string $threadId,
        public string $forum,
        public string $author
    ) {
    }
}
