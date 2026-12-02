<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Enum;

/**
 * How a person becomes a member: at once, on a request an organizer approves, or only on an invitation.
 */
enum JoinPolicy: string
{
    case Open = 'open';
    case Request = 'request';
    case Invitation = 'invitation';
}
