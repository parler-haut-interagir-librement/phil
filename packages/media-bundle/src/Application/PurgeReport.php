<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application;

/**
 * What a purge of `MediaPurge` did.
 */
final readonly class PurgeReport
{
    /**
     * @param int $derivedDeleted the media whose orphaned derived files were deleted
     * @param int $derivedFailed  the media whose derived files failed again, left for the next purge
     * @param int $staleOriginals the stale public originals erased
     */
    public function __construct(
        public int $derivedDeleted,
        public int $derivedFailed,
        public int $staleOriginals,
    ) {
    }
}
