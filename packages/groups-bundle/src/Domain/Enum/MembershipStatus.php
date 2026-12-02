<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Enum;

/**
 * Where a membership stands. Only an active membership gives a role.
 */
enum MembershipStatus: string
{
    /** The person asked to join a group that approves its members. */
    case Requested = 'requested';

    /** An organizer invited the person, who has not accepted yet. */
    case Invited = 'invited';

    case Active = 'active';
}
