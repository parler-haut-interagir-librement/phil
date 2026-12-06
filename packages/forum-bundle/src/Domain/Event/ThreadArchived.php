<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A thread was archived: by a moderator, or by its timer or inactivity when `by` is null. Identifiers only.
 */
final readonly class ThreadArchived
{
    public function __construct(
        public string $threadId,
        public ?string $by = null
    ) {
    }
}
