<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Enum;

/**
 * The order a podcast is heard in, the `itunes:type` of its feed.
 */
enum ShowType: string
{
    /** Each episode stands alone: the newest comes first. */
    case Episodic = 'episodic';

    /** A story told in order: the first of a season comes first. */
    case Serial = 'serial';
}
