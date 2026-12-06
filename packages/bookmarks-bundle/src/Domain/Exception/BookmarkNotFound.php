<?php

declare(strict_types=1);

namespace Phil\BookmarksBundle\Domain\Exception;

use RuntimeException;

/**
 * No bookmark of the member goes by the identifier given: a bookmark of another member answers as an unknown one.
 */
final class BookmarkNotFound extends RuntimeException implements BookmarksExceptionInterface
{
    public static function of(string $bookmark): self
    {
        return new self(\sprintf('No bookmark goes by "%s".', mb_scrub(mb_substr($bookmark, 0, 40))));
    }
}
