<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Event;

use DateTimeImmutable;

/**
 * An episode is published, now or at a date to come: `at`. Nothing is dispatched when that date comes.
 */
final readonly class EpisodePublished
{
    public function __construct(
        public string $podcast,
        public string $episode,
        public DateTimeImmutable $at,
    ) {
    }
}
