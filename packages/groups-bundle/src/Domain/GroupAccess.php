<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain;

use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;

/**
 * What a person sees of a group, from its visibility and the person's membership, if any.
 */
final class GroupAccess
{
    private function __construct()
    {
    }

    /**
     * Whether the person knows the group exists and sees its card: every group but a secret one, which only its
     * members, the people who asked and the people invited see.
     */
    public static function seesCard(Group $group, ?Membership $membership): bool
    {
        return $membership instanceof Membership || $group->visibility()->showsCardToOutsiders();
    }

    /**
     * Whether the person sees the content of the group: everyone for a public or unlisted group, its active members
     * otherwise.
     */
    public static function seesContent(Group $group, ?Membership $membership): bool
    {
        return true === $membership?->isActive() || $group->visibility()->showsContentToOutsiders();
    }
}
