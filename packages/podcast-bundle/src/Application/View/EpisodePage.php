<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application\View;

use Phil\PodcastBundle\Domain\ValueObject\Person;
use Phil\PodcastBundle\Domain\ValueObject\ShowDetails;

/**
 * The page of an episode, with its chapters and its transcripts.
 */
final readonly class EpisodePage
{
    /**
     * @param list<Person>          $persons     the people of the episode, else those of the podcast
     * @param list<ShownChapter>    $chapters
     * @param list<ShownTranscript> $transcripts
     */
    public function __construct(
        public string $podcastSlug,
        public ShowDetails $podcast,
        public string $podcastUrl,
        public string $feedUrl,
        public ShownEpisode $episode,
        public array $persons,
        public array $chapters,
        public array $transcripts,
        public bool $private,
    ) {
    }
}
