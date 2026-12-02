<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Application;

use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\Spaces\SpaceTab;

/**
 * The page of a group as one person sees it: the group, the person's membership, whether its content shows, the tabs
 * of its active modules and the number of its members.
 */
final readonly class GroupPage
{
    /**
     * @param list<SpaceTab> $tabs none when the content does not show
     */
    public function __construct(
        public Group $group,
        public ?Membership $membership,
        public bool $contentVisible,
        public array $tabs,
        public int $memberCount,
    ) {
    }

    /** The role of the person, when an active member. */
    public function role(): ?GroupRole
    {
        return true === $this->membership?->isActive() ? $this->membership->role() : null;
    }

    /** Whether the page offers the person to join or to ask: neither a member, nor asked, nor in a group on invitation only unless invited. */
    public function canJoin(): bool
    {
        if (!$this->membership instanceof Membership) {
            return JoinPolicy::Invitation !== $this->group->joinPolicy();
        }

        return MembershipStatus::Invited === $this->membership->status();
    }

    /** Whether the person manages the members, and sees the requests. */
    public function managesMembers(): bool
    {
        return true === $this->membership?->managesMembers();
    }
}
