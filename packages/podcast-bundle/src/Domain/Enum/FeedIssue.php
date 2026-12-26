<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Enum;

/**
 * What a directory may hold against a feed. The sentence shown is the translation `feed_issue.<value>` of the domain
 * `phil_podcast`.
 */
enum FeedIssue: string
{
    case NoEpisode = 'no_episode';

    /** Past the bytes the standard allows, the text may be cut or refused. */
    case LongDescription = 'long_description';

    /** The address of the cover ends with neither `.jpg`, `.jpeg` nor `.png`. */
    case CoverType = 'cover_type';

    /** A serial podcast numbers its episodes. */
    case MissingNumber = 'missing_number';

    public function translationKey(): string
    {
        return 'feed_issue.'.$this->value;
    }
}
