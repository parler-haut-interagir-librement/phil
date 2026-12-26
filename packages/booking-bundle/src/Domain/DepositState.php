<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Domain;

/**
 * Where the deposit of an appointment stands.
 */
enum DepositState: string
{
    /** Its appointment is held until it is paid. */
    case Awaited = 'awaited';

    /** Paid; on a cancelled appointment, a refund that failed and is asked again. */
    case Paid = 'paid';

    /** Given back: the appointment was cancelled on time, by the organiser, or could no longer be booked. */
    case Refunded = 'refunded';

    /** Kept, in place of a fee: the appointment was cancelled past its notice, or missed. */
    case Kept = 'kept';

    /** Never paid: the hold expired or was given up. */
    case Lapsed = 'lapsed';
}
