<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application\Delivery;

/**
 * How the delivery of a notification to one recipient ended.
 */
enum DeliveryStatus: string
{
    /**
     * The centre kept it, or a channel accepted it, or both; or the recipient's own choices — a channel turned off,
     * quiet hours — left nothing to try.
     */
    case Sent = 'sent';

    /** The same notification was already delivered to the recipient within its window; nothing was sent again. */
    case Duplicate = 'duplicate';

    /** The recipient reached their limit: the centre kept it, no other channel was tried. */
    case RateLimited = 'rate_limited';

    /** A delivery guard says it no longer holds: nothing was kept nor sent. */
    case Withdrawn = 'withdrawn';

    /** No channel took it; in the `first_success` mode, none outside the centre, whether the centre kept it or not. */
    case Failed = 'failed';
}
