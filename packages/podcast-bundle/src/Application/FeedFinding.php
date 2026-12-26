<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Application;

use Phil\PodcastBundle\Domain\Enum\FeedIssue;

/**
 * Something to correct before a feed goes to the directories.
 */
final readonly class FeedFinding
{
    /**
     * @param string|null $episode the title of the episode it is about; null for the podcast itself
     */
    public function __construct(
        public FeedIssue $issue,
        public ?string $episode = null,
    ) {
    }
}
