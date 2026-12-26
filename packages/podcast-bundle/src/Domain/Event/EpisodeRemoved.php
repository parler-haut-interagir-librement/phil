<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Event;

/**
 * An episode is removed, with its audio, its chapters, its transcripts and its download counts.
 */
final readonly class EpisodeRemoved
{
    public function __construct(
        public string $podcast,
        public string $episode,
    ) {
    }
}
