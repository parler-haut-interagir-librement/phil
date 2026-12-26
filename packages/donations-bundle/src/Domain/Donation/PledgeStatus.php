<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Donation;

/**
 * Where a monthly pledge stands.
 */
enum PledgeStatus: string
{
    /** Charged each month on its day. */
    case Active = 'active';

    /** Not charged until the donor resumes it; its months are skipped, never caught up. */
    case Paused = 'paused';

    /** Ended for good: never charged again. */
    case Cancelled = 'cancelled';
}
