<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Event;

/**
 * The date a member set on a bookmark came: the application tells the member, by phil/notifications-bundle or its own
 * channel. Dispatched once, after the reminder is saved as sent. Identifiers only.
 */
final readonly class BookmarkReminderDue
{
    public function __construct(
        public string $bookmarkId,
        public string $member,
        public string $targetType,
        public string $targetId,
    ) {
    }
}
