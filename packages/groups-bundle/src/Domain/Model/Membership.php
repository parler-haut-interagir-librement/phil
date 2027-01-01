<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Identifier;

/**
 * A person's place in a group: a request, an invitation, or an active membership with its role. One per person and
 * group.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_groups_membership_member', columns: ['member'])]
final class Membership
{
    public const string TABLE = 'phil_groups_membership';

    #[ORM\Id]
    #[ORM\Column(name: 'group_id', length: 26, options: ['fixed' => true])]
    private string $groupId;

    #[ORM\Id]
    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    #[ORM\Column(name: 'role', length: 16)]
    private string $role;

    #[ORM\Column(name: 'status', length: 16)]
    private string $status;

    #[ORM\Column(name: 'invited_by', length: Identifier::MAX_MEMBER_LENGTH, nullable: true)]
    private ?string $invitedBy;

    #[ORM\Column(name: 'joined_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $joinedAt;

    public function __construct(string $groupId, string $member, GroupRole $role, MembershipStatus $status, #[ORM\Column(name: 'changed_at', type: 'datetime_immutable')]
        private DateTimeImmutable $changedAt, ?string $invitedBy = null)
    {
        $this->groupId = Identifier::id($groupId, 'group');
        $this->member = Identifier::member($member);
        $this->role = $role->value;
        $this->status = $status->value;
        $this->invitedBy = null === $invitedBy ? null : Identifier::member($invitedBy);
        $this->joinedAt = MembershipStatus::Active === $status ? $changedAt : null;
    }

    /** The request approved, or the invitation accepted. */
    public function activate(DateTimeImmutable $at): void
    {
        $this->status = MembershipStatus::Active->value;
        $this->changedAt = $at;
        $this->joinedAt = $at;
    }

    public function changeRole(GroupRole $role, DateTimeImmutable $at): void
    {
        $this->role = $role->value;
        $this->changedAt = $at;
    }

    public function groupId(): string
    {
        return $this->groupId;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function role(): GroupRole
    {
        return GroupRole::from($this->role);
    }

    public function status(): MembershipStatus
    {
        return MembershipStatus::from($this->status);
    }

    public function isActive(): bool
    {
        return MembershipStatus::Active === $this->status();
    }

    /** Whether the membership is active with the role of organizer. */
    public function isOrganizer(): bool
    {
        return $this->isActive() && GroupRole::Organizer === $this->role();
    }

    /** Whether the membership is active with a role that manages the members. */
    public function managesMembers(): bool
    {
        return $this->isActive() && $this->role()->managesMembers();
    }

    public function invitedBy(): ?string
    {
        return $this->invitedBy;
    }

    /** When it was asked, invited, activated or given its role, the last of these. */
    public function changedAt(): DateTimeImmutable
    {
        return $this->changedAt;
    }

    /** When the member became active, or null while they have not. */
    public function joinedAt(): ?DateTimeImmutable
    {
        return $this->joinedAt;
    }

    /**
     * Names someone else as the one who invited, when this member did.
     */
    public function replaceMember(string $member, string $replacement): bool
    {
        if ($member !== $this->invitedBy) {
            return false;
        }

        $this->invitedBy = Identifier::member($replacement);

        return true;
    }
}
