<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A moderator moved a thread to another forum. Identifiers only.
 */
final readonly class ThreadMoved
{
    public function __construct(
        public string $threadId,
        public string $from,
        public string $to,
        public string $by
    ) {
    }
}
