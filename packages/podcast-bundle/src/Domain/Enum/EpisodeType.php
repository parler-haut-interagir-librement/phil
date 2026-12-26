<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Enum;

/**
 * What an episode is, the `itunes:episodeType` of the feed.
 */
enum EpisodeType: string
{
    case Full = 'full';
    case Trailer = 'trailer';
    case Bonus = 'bonus';
}
