<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Enum;

/**
 * What the timer of a thread does when it falls due.
 */
enum TimerAction: string
{
    /** Closes the thread to replies. */
    case Close = 'close';

    /** Opens a closed thread again: a closing for a while. */
    case Open = 'open';

    /** Archives the thread: it takes no replies nor votes, and leaves the listings. */
    case Archive = 'archive';

    /** Unpins the thread. */
    case Unpin = 'unpin';
}
