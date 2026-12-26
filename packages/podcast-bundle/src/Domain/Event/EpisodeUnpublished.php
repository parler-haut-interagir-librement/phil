<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Event;

/**
 * An episode is a draft again.
 */
final readonly class EpisodeUnpublished
{
    public function __construct(
        public string $podcast,
        public string $episode,
    ) {
    }
}
