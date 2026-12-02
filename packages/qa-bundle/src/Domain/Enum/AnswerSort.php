<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Enum;

/**
 * The orders of the answers on the page of a question; the accepted answer comes first in each.
 */
enum AnswerSort: string
{
    /** The Best sort of phil/ranking: the lower bound of the share of votes, so that a few votes count less than many. */
    case Votes = 'votes';

    /** The newest first. */
    case Newest = 'newest';

    /** The oldest first. */
    case Oldest = 'oldest';
}
