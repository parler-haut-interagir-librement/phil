<?php

declare(strict_types=1);

namespace Phil\PressAccreditation;

/**
 * Where a request stands. Pending waits for a reviewer; approved holds a badge; refused and withdrawn may be appealed
 * once, which makes them pending again; cancelled, by the applicant, is final.
 */
enum Status: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Refused = 'refused';
    case Withdrawn = 'withdrawn';
    case Cancelled = 'cancelled';
}
