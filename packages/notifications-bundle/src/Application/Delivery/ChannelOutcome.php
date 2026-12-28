<?php

declare(strict_types=1);

namespace Phil\NotificationsBundle\Application\Delivery;

/**
 * What one attempt on one channel gave.
 */
enum ChannelOutcome
{
    /** The transport or the push service accepted the message: accepted by the provider, not yet delivered. */
    case Accepted;

    /** The recipient cannot be reached on the channel: no address, or no subscription the push service still knows. */
    case Unreachable;

    /** The transport or the push service refused the message for now, or did not answer: a later attempt may succeed. */
    case Refused;

    /** The push service refused the message for good, or it cannot be written: sending it again would end the same. */
    case Rejected;
}
