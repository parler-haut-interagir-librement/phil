<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Membership;

/**
 * Where a membership stands at an instant, computed from its dates rather than entered by hand.
 */
enum MembershipStatus: string
{
    /** Granted, its period not started yet. */
    case Pending = 'pending';

    /** In the first period the member ever held. */
    case New = 'new';

    /** In a period after the first. */
    case Current = 'current';

    /** Past its end, still within the level's grace period: renewed now, it keeps its continuity. */
    case Grace = 'grace';

    /** Past its grace period: renewed now, a new continuous run starts. */
    case Expired = 'expired';

    /** Ended before its term, by hand or with the subscription that paid it. */
    case Cancelled = 'cancelled';

    /**
     * Whether the member counts as a member: in the roster, for a quorum, for the products and quotas of the level.
     */
    public function inGoodStanding(): bool
    {
        return self::New === $this || self::Current === $this || self::Grace === $this;
    }

    /**
     * The better of two statuses, for a member who holds several memberships.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Current => 5,
            self::New => 4,
            self::Grace => 3,
            self::Pending => 2,
            self::Expired => 1,
            self::Cancelled => 0,
        };
    }
}
