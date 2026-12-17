<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Application\Subscription;

enum SubscriptionStatus: string
{
    /**
     * Asked for, the link of its confirmation sent and not yet followed.
     */
    case Pending = 'pending';

    case Confirmed = 'confirmed';

    case Stopped = 'stopped';
}
