<?php

declare(strict_types=1);

namespace Phil\FeedImport\Feed;

/**
 * An entry the reader left out, by its position in the feed, counted from 0, and why.
 */
final readonly class RejectedEntry
{
    public const string EMPTY = 'empty';

    public const string TOO_LARGE = 'too-large';

    /**
     * @param self::EMPTY|self::TOO_LARGE $reason no identifier, link, title nor text; or HTML past the bytes allowed
     */
    public function __construct(
        public int $position,
        public string $reason,
    ) {
    }
}
