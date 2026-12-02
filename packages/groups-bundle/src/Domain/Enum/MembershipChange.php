<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Enum;

/**
 * What happened to a membership, as the event `MembershipChanged` says it.
 */
enum MembershipChange: string
{
    case Joined = 'joined';
    case Requested = 'requested';
    case Invited = 'invited';
    case Approved = 'approved';
    case RoleChanged = 'role_changed';
    case Left = 'left';
    case Removed = 'removed';
    case Forgotten = 'forgotten';
}
