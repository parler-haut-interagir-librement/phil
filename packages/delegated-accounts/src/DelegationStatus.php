<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts;

/**
 * Where a delegation stands at a moment.
 */
enum DelegationStatus: string
{
    case Upcoming = 'upcoming';
    case Active = 'active';
    case Expired = 'expired';
    case Revoked = 'revoked';

    /**
     * The source that granted it gave no end: shown as such and refused, rather than read as a delegation that never
     * ends.
     */
    case EndUnknown = 'end-unknown';
}
