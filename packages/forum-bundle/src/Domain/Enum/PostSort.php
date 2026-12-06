<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Enum;

/**
 * The orders of the replies of a thread.
 */
enum PostSort: string
{
    /** The oldest first: the conversation as it went. */
    case Oldest = 'oldest';

    /** The newest first. */
    case Newest = 'newest';

    /** The Best sort of phil/ranking: the lower bound of Wilson on the votes. */
    case Votes = 'votes';
}
