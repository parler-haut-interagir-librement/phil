<?php

declare(strict_types=1);

namespace Phil\Ranking;

/**
 * The orders a list of entries can be sorted in. The values are stable, fit for a query string or a stored setting.
 */
enum Sort: string
{
    /** Votes weighed down by the age of the entry, halved every half-life. */
    case Hot = 'hot';

    /** Hot, measured from the latest activity rather than publication, within the bump window. */
    case Active = 'active';

    /** Hot divided by the size of the entry's community, so that small communities surface in a mixed list. */
    case Scaled = 'scaled';

    /** Many votes, split evenly between for and against. */
    case Controversial = 'controversial';

    /** The score: votes for minus votes against. Usually combined with a period. */
    case Top = 'top';

    /** The lower bound of the share of votes for, so that a few votes count less than many. */
    case Best = 'best';

    /** The most recently published first. */
    case New = 'new';

    /** The most recent activity first, within the bump window. */
    case NewComments = 'new_comments';

    /**
     * Whether the key of this sort falls with time, so that a stored key must be refreshed.
     */
    public function decays(): bool
    {
        return match ($this) {
            self::Hot, self::Active, self::Scaled => true,
            self::Controversial, self::Top, self::Best, self::New, self::NewComments => false,
        };
    }
}
