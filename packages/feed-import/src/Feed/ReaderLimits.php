<?php

declare(strict_types=1);

namespace Phil\FeedImport\Feed;

use Phil\FeedImport\Exception\InvalidLimits;

/**
 * The bounds of one read: the bytes of the whole feed, refused past them before any parsing; the entries read, those
 * after them left out and the feed marked `truncated`; and the bytes of the HTML of one entry, its summary or its
 * content, past which the entry is refused rather than cut — HTML cut anywhere is broken.
 */
final readonly class ReaderLimits
{
    public const int MIN_BYTES = 1024;

    public const int MAX_BYTES = 16 * 1024 * 1024;

    public const int MAX_ENTRIES = 1000;

    public const int MAX_CONTENT_BYTES = 2 * 1024 * 1024;

    public function __construct(
        public int $bytes = 2 * 1024 * 1024,
        public int $entries = 200,
        public int $contentBytes = 512 * 1024,
    ) {
        if ($bytes < self::MIN_BYTES || $bytes > self::MAX_BYTES) {
            throw InvalidLimits::outOfRange('The bytes of a feed', $bytes, self::MIN_BYTES, self::MAX_BYTES);
        }

        if ($entries < 1 || $entries > self::MAX_ENTRIES) {
            throw InvalidLimits::outOfRange('The entries of a feed', $entries, 1, self::MAX_ENTRIES);
        }

        if ($contentBytes < self::MIN_BYTES || $contentBytes > self::MAX_CONTENT_BYTES) {
            throw InvalidLimits::outOfRange('The bytes of the HTML of an entry', $contentBytes, self::MIN_BYTES, self::MAX_CONTENT_BYTES);
        }
    }
}
