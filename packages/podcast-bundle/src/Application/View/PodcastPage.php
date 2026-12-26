<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\View;

use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;

/**
 * The page of a podcast: what it says of itself and a page of its episodes, the newest first, or the oldest
 * first when it is serial.
 */
final readonly class PodcastPage
{
    /**
     * @param list<ShownEpisode> $episodes
     * @param bool               $private  whether it lists what only a subscriber sees
     */
    public function __construct(
        public string $slug,
        public ShowDetails $details,
        public string $feedUrl,
        public array $episodes,
        public int $page,
        public int $pages,
        public bool $private,
    ) {
    }
}
