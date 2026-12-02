<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Enum;

/**
 * The role of a member in a group. Its value is the role the group's space gives permissions to.
 */
enum GroupRole: string
{
    /** Runs the group: its settings, its roles, its deletion. A group keeps at least one. */
    case Organizer = 'organizer';

    /** Helps run it: invites, approves, removes members, schedules meetings. */
    case CoOrganizer = 'co_organizer';

    case Member = 'member';

    /** Whether the role manages the members: an organizer or a co-organizer. */
    public function managesMembers(): bool
    {
        return self::Member !== $this;
    }
}
