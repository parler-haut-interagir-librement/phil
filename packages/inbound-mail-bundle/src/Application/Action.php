<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Application;

/**
 * What the screening does with a message that fails one of its checks.
 */
enum Action: string
{
    /** Delivered as if the check had passed. */
    case Accept = 'accept';

    /** Delivered marked held, for a moderator. */
    case Hold = 'hold';

    /** Refused; the handler never sees it. */
    case Reject = 'reject';
}
