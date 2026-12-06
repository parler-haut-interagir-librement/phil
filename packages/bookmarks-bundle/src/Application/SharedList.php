<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Application;

/**
 * A list as its secret link shows it: its name and its bookmarks, never its member nor their notes.
 */
final readonly class SharedList
{
    /**
     * @param list<SharedBookmark> $bookmarks
     */
    public function __construct(
        public string $name,
        public array $bookmarks,
    ) {
    }
}
