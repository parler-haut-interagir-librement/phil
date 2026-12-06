<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Event;

/**
 * A member bookmarked a target they had not kept yet. Identifiers only.
 */
final readonly class BookmarkAdded
{
    public function __construct(
        public string $bookmarkId,
        public string $member,
        public string $targetType,
        public string $targetId,
    ) {
    }
}
