<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Exception;

use RuntimeException;

/**
 * The member keeps as many bookmarks, or as many lists, as the application allows.
 */
final class LimitReached extends RuntimeException implements BookmarksExceptionInterface
{
    public static function bookmarks(int $limit): self
    {
        return new self(\sprintf('A member keeps at most %d bookmarks.', $limit));
    }

    public static function lists(int $limit): self
    {
        return new self(\sprintf('A member keeps at most %d lists.', $limit));
    }
}
