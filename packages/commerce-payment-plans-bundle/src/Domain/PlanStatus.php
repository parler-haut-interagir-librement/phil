<?php

declare(strict_types=1);

namespace Phil\CommercePaymentPlansBundle\Domain;

/**
 * Where a payment plan stands.
 *
 *     active → completed (the last instalment paid)
 *     active → defaulted (an instalment still unpaid once its correction period is over)
 *     active → cancelled
 */
enum PlanStatus: string
{
    /** Instalments are still to pay; the goods wait. */
    case Active = 'active';

    /** Paid in full: the goods may leave. */
    case Completed = 'completed';

    /** An instalment was not paid by the end of its correction period. */
    case Defaulted = 'defaulted';

    /** Given up by the buyer or the shop. */
    case Cancelled = 'cancelled';

    /** Whether nothing moves any more. */
    public function isClosed(): bool
    {
        return self::Active !== $this;
    }
}
