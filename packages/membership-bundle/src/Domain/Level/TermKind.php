<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Level;

/**
 * How the periods of a level are counted.
 */
enum TermKind: string
{
    /** From the day the member joins or renews: a year from 10 June ends on 10 June. */
    case Anniversary = 'anniversary';

    /** On the organization's calendar: every membership of a calendar year ends on 1 January, whenever it started. */
    case Fixed = 'fixed';

    /** Never ends. */
    case Lifetime = 'lifetime';
}
