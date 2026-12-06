<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A member replied in a thread, to its opening or to a post. Identifiers only.
 */
final readonly class ReplyPosted
{
    public function __construct(
        public string $postId,
        public string $threadId,
        public string $author,
        public ?string $parentId = null
    ) {
    }
}
