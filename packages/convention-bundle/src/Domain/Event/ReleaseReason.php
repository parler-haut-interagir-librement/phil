<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Event;

/**
 * Why a paid seat was given up.
 */
enum ReleaseReason: string
{
    /** The player, or the organisers for them, withdrew the sign-up. */
    case Withdrawn = 'withdrawn';

    /** The session was cancelled with its sign-ups. */
    case SessionCancelled = 'session_cancelled';

    /** The order that paid it was refunded: nothing is owed any more. */
    case Refunded = 'refunded';
}
