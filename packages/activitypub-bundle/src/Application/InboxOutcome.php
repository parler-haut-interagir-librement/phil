<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Application;

enum InboxOutcome
{
    case Followed;

    /** A Follow that waits for its actor to accept it. */
    case Held;

    case Unfollowed;

    /** Handed to the listeners of ActivityReceived. */
    case Received;

    /** About an actor the site does not have, or a Follow it does not hold: nothing to do. */
    case Ignored;
}
