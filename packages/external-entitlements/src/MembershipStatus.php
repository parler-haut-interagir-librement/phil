<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements;

/**
 * Where a supporter stands with the platform, in the words every adapter maps to.
 */
enum MembershipStatus: string
{
    /** Paying, and renewed by the platform. */
    case Active = 'active';

    /** The last renewal failed; what was paid stays honoured. */
    case Lapsed = 'lapsed';

    /** Cancelled by the supporter or gone from the platform; what was paid stays honoured. */
    case Cancelled = 'cancelled';

    /** Refunded or flagged as fraud: nothing stays. */
    case Revoked = 'revoked';

    /** A follower who never paid. */
    case None = 'none';

    /**
     * Whether the supporter paid for some period: a revoked payment and a free follow grant nothing.
     */
    public function hasPaid(): bool
    {
        return self::Revoked !== $this && self::None !== $this;
    }
}
