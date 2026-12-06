<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A thread was deleted with its replies and votes. Identifiers only.
 */
final readonly class ThreadDeleted
{
    public function __construct(
        public string $threadId,
        public string $forum,
        public string $by
    ) {
    }
}
