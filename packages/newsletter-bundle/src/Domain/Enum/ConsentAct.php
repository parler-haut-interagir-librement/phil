<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Domain\Enum;

/**
 * What a record of the consent history says happened.
 */
enum ConsentAct: string
{
    /** The subscription was asked for, on a list with a double opt-in: nothing is sent until it is confirmed. */
    case Requested = 'requested';

    /** Consent was given: a double opt-in confirmed, or a subscription without one. */
    case Given = 'given';

    /** Consent was withdrawn. */
    case Withdrawn = 'withdrawn';
}
