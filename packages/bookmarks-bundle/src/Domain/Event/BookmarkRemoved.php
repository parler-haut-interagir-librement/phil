<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Event;

/**
 * A member removed one of their bookmarks. Identifiers only.
 */
final readonly class BookmarkRemoved
{
    public function __construct(
        public string $bookmarkId,
        public string $member,
        public string $targetType,
        public string $targetId,
    ) {
    }
}
