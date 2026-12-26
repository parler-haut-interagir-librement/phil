<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\Import;

use Phil\PodcastBundle\Domain\Model\Episode;

/**
 * An episode after its import.
 */
final readonly class ImportedEpisode
{
    /**
     * @param bool $added whether this import added it; false when it was already here
     */
    public function __construct(
        public Episode $episode,
        public bool $added,
    ) {
    }
}
