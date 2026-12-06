<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Enum;

/**
 * The orders of a list of ideas, each followed by the newest first.
 */
enum IdeaSort: string
{
    /** The Hot key of phil/ranking: supports, weighed down by age. */
    case Hot = 'hot';

    /** The most supports first. */
    case Top = 'top';

    /** The newest first. */
    case New = 'new';

    /** The latest activity first: a support, a status, a response. */
    case Active = 'active';
}
