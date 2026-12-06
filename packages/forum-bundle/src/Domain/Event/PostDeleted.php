<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A reply was deleted with its votes. Identifiers only.
 */
final readonly class PostDeleted
{
    public function __construct(
        public string $postId,
        public string $threadId,
        public string $by
    ) {
    }
}
