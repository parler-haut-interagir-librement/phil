<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Event;

/**
 * A moderator, or the moderation queue when `by` is null, hid a thread or a reply, or showed it again. Identifiers only.
 */
final readonly class VisibilityChanged
{
    public function __construct(
        public string $subjectId,
        public string $threadId,
        public string $visibility,
        public ?string $by = null
    ) {
    }
}
