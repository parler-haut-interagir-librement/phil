<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application;

use InvalidArgumentException;

/**
 * A page of a list's feed, latest first, and the cursor of the one after it.
 */
final readonly class ListFeedPage
{
    /**
     * @param list<ListFeedItem> $items
     * @param string|null        $next  what the next page reads after, `ListFeedQuery::MAX_CURSOR_LENGTH` bytes at most, without a control character; null on the last page
     *
     * @throws InvalidArgumentException when the cursor is empty, too long, or holds a control character
     */
    public function __construct(
        public array $items = [],
        public ?string $next = null,
    ) {
        if (null !== $next && !ListFeedQuery::takes($next)) {
            throw new InvalidArgumentException(\sprintf('The cursor of the next page is 1 to %d bytes of UTF-8 without a control character, or null on the last page.', ListFeedQuery::MAX_CURSOR_LENGTH));
        }
    }
}
