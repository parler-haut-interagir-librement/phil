<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Membership;

/**
 * Where a membership comes from. A member may hold several, one per source: when a subscription ends, only the
 * membership it paid ends with it.
 */
enum SourceKind: string
{
    /** Paid period by period by a subscription of phil/commerce-subscription-bundle; it follows the subscription. */
    case Subscription = 'subscription';

    /** Paid once by an order of the commerce. */
    case Purchase = 'purchase';

    /** Granted by hand: honorary, staff, a gift outside the commerce. */
    case Manual = 'manual';

    /** Brought from another register. */
    case Import = 'import';
}
