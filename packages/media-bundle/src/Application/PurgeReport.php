<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application;

use DateTimeImmutable;

/**
 * What a purge of `MediaPurge` did.
 */
final readonly class PurgeReport
{
    /**
     * @param int                    $derivedDeleted the media whose orphaned derived files were deleted
     * @param int                    $derivedFailed  the media whose derived files failed again, left for the next purge
     * @param int                    $staleOriginals the stale public originals erased
     * @param int                    $derivedLeft    the media whose derived files are still to be deleted, tried in this purge or not
     * @param DateTimeImmutable|null $oldestLeft     when the deletion of the oldest of them was asked, in UTC
     */
    public function __construct(
        public int $derivedDeleted,
        public int $derivedFailed,
        public int $staleOriginals,
        public int $derivedLeft = 0,
        public ?DateTimeImmutable $oldestLeft = null,
    ) {
    }
}
