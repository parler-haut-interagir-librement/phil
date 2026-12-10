<?php

declare(strict_types=1);

namespace Phil\AbandonedCartBundle\Domain;

/**
 * Why a cart is no longer watched for a reminder.
 */
enum WatchEnd: string
{
    /** The order was paid. */
    case Purchased = 'purchased';

    /** The order was cancelled or expired. */
    case Cancelled = 'cancelled';

    /** The order is gone, quoted or placed: there is no cart left to remind of. */
    case NotACart = 'not_a_cart';

    /** The cart holds no line any more. */
    case Emptied = 'emptied';

    /** The address no longer consents. */
    case ConsentWithdrawn = 'consent_withdrawn';

    /** The cart was left longer than the policy's window: a reminder that late would not be about a cart in mind. */
    case Stale = 'stale';
}
