<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

/**
 * Who sees a list and who adds to it.
 */
enum Access: string
{
    /** Its curators alone, the owner and the collaborators, see the list and add to it: the default. */
    case Private = 'private';

    /** Anyone who has the list's address sees it, signed in or not; its curators alone add to it. */
    case Closed = 'closed';

    /**
     * Anyone sees the list; any member the contribution policy accepts adds to it, and changes or removes the entries
     * they added.
     */
    case Open = 'open';
}
