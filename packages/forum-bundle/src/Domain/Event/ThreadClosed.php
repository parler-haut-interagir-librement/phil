<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A thread was closed to replies: by a moderator, or by its timer when `by` is null. Identifiers only.
 */
final readonly class ThreadClosed
{
    public function __construct(
        public string $threadId,
        public ?string $by = null
    ) {
    }
}
