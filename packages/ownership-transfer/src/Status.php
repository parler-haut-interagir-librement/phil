<?php

declare(strict_types=1);

namespace Phil\OwnershipTransfer;

/**
 * Where a transfer stands. Only a pending offer changes; every other status is final.
 */
enum Status: string
{
    /** Offered, waiting for the recipient's answer until it expires. */
    case Pending = 'pending';

    /** The recipient accepted: the resource changed hands. */
    case Accepted = 'accepted';

    /** The recipient declined. */
    case Declined = 'declined';

    /** Withdrawn by the one who made it, or by the library when the resource changed hands another way. */
    case Cancelled = 'cancelled';

    /** No answer came before it expired. */
    case Expired = 'expired';

    /** An administrator moved the resource without an offer: it changed hands. */
    case Forced = 'forced';

    /**
     * Whether the resource changed hands through this transfer.
     */
    public function moved(): bool
    {
        return self::Accepted === $this || self::Forced === $this;
    }
}
