<?php

declare(strict_types=1);

namespace Phil\EquipmentRental;

/**
 * Where a rental stands. The values are stable: an application keeps them and translates them.
 */
enum RentalStatus: string
{
    /** Its pieces are kept until its hold expires. */
    case Held = 'held';

    /** Booked, not collected yet. */
    case Confirmed = 'confirmed';

    /** Collected: some of its pieces are still out. */
    case Out = 'out';

    /** Every piece is back or written off. */
    case Returned = 'returned';

    case Cancelled = 'cancelled';

    /** A hold that was not confirmed in time. */
    case Expired = 'expired';

    /**
     * Whether nothing is left to collect or to bring back.
     */
    public function isClosed(): bool
    {
        return \in_array($this, [self::Returned, self::Cancelled, self::Expired], true);
    }
}
