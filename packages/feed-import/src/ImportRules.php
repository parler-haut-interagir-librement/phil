<?php

declare(strict_types=1);

namespace Phil\FeedImport;

use Phil\FeedImport\Exception\InvalidLimits;

/**
 * What one read may bring in, so that a feed followed for the first time, or one that republishes its archive, does
 * not flood a space:
 *
 * - `maxNew`: the newest new entries kept from one read, the others marked seen and counted as skipped;
 * - `maxAgeDays`: a new entry dated further back is marked seen and skipped; an entry without a date is kept; null
 *   for no bound;
 * - `maxSeen`: the keys remembered per source, those of the last read first; an entry forgotten and still in the feed
 *   would come back as new, so the bound is well above the length of a feed.
 */
final readonly class ImportRules
{
    public const int MAX_NEW = 1000;

    public const int MAX_AGE_DAYS = 36_500;

    public const int MIN_SEEN = 100;

    public const int MAX_SEEN = 10_000;

    public function __construct(
        public int $maxNew = 50,
        public ?int $maxAgeDays = null,
        public int $maxSeen = 2_000,
    ) {
        if ($maxNew < 1 || $maxNew > self::MAX_NEW) {
            throw InvalidLimits::outOfRange('The new entries of a read', $maxNew, 1, self::MAX_NEW);
        }

        if (null !== $maxAgeDays && ($maxAgeDays < 1 || $maxAgeDays > self::MAX_AGE_DAYS)) {
            throw InvalidLimits::outOfRange('The age of a new entry, in days,', $maxAgeDays, 1, self::MAX_AGE_DAYS);
        }

        if ($maxSeen < self::MIN_SEEN || $maxSeen > self::MAX_SEEN) {
            throw InvalidLimits::outOfRange('The entries remembered per source', $maxSeen, self::MIN_SEEN, self::MAX_SEEN);
        }
    }
}
