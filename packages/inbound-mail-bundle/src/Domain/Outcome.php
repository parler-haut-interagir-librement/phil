<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain;

/**
 * What became of a received message.
 */
enum Outcome: string
{
    /** Handed to its route's handler, to be created as the handler decides. */
    case Delivered = 'delivered';

    /** Handed to its route's handler marked held, to wait for a moderator. */
    case Held = 'held';

    /** Refused: the handler never sees it. */
    case Rejected = 'rejected';

    /** Sent by a program (`Auto-Submitted`), or already incinerated: nothing to do. */
    case Ignored = 'ignored';

    /** No route takes any of its recipients. */
    case Unrouted = 'unrouted';

    /** Already received under the same key. */
    case Duplicate = 'duplicate';
}
