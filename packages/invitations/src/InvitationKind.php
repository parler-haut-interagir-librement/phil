<?php

declare(strict_types=1);

namespace Phil\Invitations;

/**
 * A personal invitation goes to one email address and is accepted once, by a person who verified that address; a
 * shared invitation is a link that several people accept, up to its number of uses, from the domains it allows.
 */
enum InvitationKind: string
{
    case Personal = 'personal';
    case Shared = 'shared';
}
