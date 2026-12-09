<?php

declare(strict_types=1);

namespace Phil\UserLists;

/**
 * Which replies the feed of a list shows: a choice the owner makes, which the feature composing the feed reads.
 */
enum RepliesPolicy: string
{
    /** Replies of the list's members to anyone the owner follows. */
    case Followed = 'followed';

    /** Replies of the list's members to one another only: the default. */
    case List = 'list';

    /** No reply at all. */
    case None = 'none';
}
