<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A closed thread was opened again: by a moderator, or by its timer when `by` is null. Identifiers only.
 */
final readonly class ThreadOpened
{
    public function __construct(
        public string $threadId,
        public ?string $by = null
    ) {
    }
}
