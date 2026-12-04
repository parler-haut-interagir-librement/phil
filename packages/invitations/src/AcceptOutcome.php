<?php

declare(strict_types=1);

namespace Phil\Invitations;

/**
 * What a store's atomic acceptance did: recorded a new use, found this member already recorded, or found the invitation
 * no longer usable at that moment.
 */
enum AcceptOutcome
{
    case Accepted;
    case AlreadyAccepted;
    case Unavailable;
}
