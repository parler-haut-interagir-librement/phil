<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Infrastructure\Memory;

use Override;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;

/**
 * The groups and memberships in memory, for tests and scripts. It keeps the objects saved, as an entity manager does.
 */
final class InMemoryGroupRepository implements GroupRepositoryInterface
{
    /** @var array<string, Group> by identifier */
    private array $groups = [];

    /** @var array<string, array<string, Membership>> by group, then member */
    private array $memberships = [];

    /** Undoes nothing when the work throws: what it wrote stays. */
    #[Override]
    public function transactional(callable $work): mixed
    {
        return $work();
    }

    #[Override]
    public function lock(string $id): ?Group
    {
        return $this->find($id);
    }

    #[Override]
    public function find(string $id): ?Group
    {
        return $this->groups[$id] ?? null;
    }

    #[Override]
    public function findBySlug(string $slug): ?Group
    {
        foreach ($this->groups as $group) {
            if ($slug === $group->slug()) {
                return $group;
            }
        }

        return null;
    }

    #[Override]
    public function save(Group $group): void
    {
        $this->groups[$group->id()] = $group;
    }

    #[Override]
    public function remove(Group $group): void
    {
        unset($this->groups[$group->id()], $this->memberships[$group->id()]);
    }

    #[Override]
    public function listed(int $limit, int $offset): array
    {
        $listed = array_filter($this->groups, static fn (Group $group): bool => $group->visibility()->isListed());
        usort($listed, static fn (Group $one, Group $other): int => [$one->name(), $one->id()] <=> [$other->name(), $other->id()]);

        return \array_slice($listed, $offset, $limit);
    }

    #[Override]
    public function membership(string $groupId, string $member): ?Membership
    {
        return $this->memberships[$groupId][$member] ?? null;
    }

    #[Override]
    public function currentMembership(string $groupId, string $member): ?Membership
    {
        return $this->membership($groupId, $member);
    }

    #[Override]
    public function saveMembership(Membership $membership): void
    {
        $this->memberships[$membership->groupId()][$membership->member()] = $membership;
    }

    #[Override]
    public function removeMembership(Membership $membership): void
    {
        unset($this->memberships[$membership->groupId()][$membership->member()]);
    }

    #[Override]
    public function members(string $groupId, int $limit, int $offset): array
    {
        $members = $this->withStatus($groupId, MembershipStatus::Active);
        usort($members, static fn (Membership $one, Membership $other): int => [self::rank($one->role()), $one->changedAt(), $one->member()] <=> [self::rank($other->role()), $other->changedAt(), $other->member()]);

        return \array_slice($members, $offset, $limit);
    }

    #[Override]
    public function requests(string $groupId, int $limit, int $offset): array
    {
        $requests = $this->withStatus($groupId, MembershipStatus::Requested);
        usort($requests, static fn (Membership $one, Membership $other): int => [$one->changedAt(), $one->member()] <=> [$other->changedAt(), $other->member()]);

        return \array_slice($requests, $offset, $limit);
    }

    #[Override]
    public function countMembers(string $groupId): int
    {
        return \count($this->withStatus($groupId, MembershipStatus::Active));
    }

    #[Override]
    public function countOrganizers(string $groupId): int
    {
        return \count(array_filter($this->memberships[$groupId] ?? [], static fn (Membership $membership): bool => $membership->isOrganizer()));
    }

    #[Override]
    public function membershipsOf(string $member, int $limit, ?string $after = null): array
    {
        $memberships = [];

        foreach ($this->memberships as $groupId => $members) {
            if ($groupId > ($after ?? '') && isset($members[$member])) {
                $memberships[$groupId] = $members[$member];
            }
        }

        ksort($memberships, \SORT_STRING);

        return \array_slice(array_values($memberships), 0, $limit);
    }

    /**
     * @return list<Membership>
     */
    private function withStatus(string $groupId, MembershipStatus $status): array
    {
        return array_values(array_filter($this->memberships[$groupId] ?? [], static fn (Membership $membership): bool => $status === $membership->status()));
    }

    private static function rank(GroupRole $role): int
    {
        return match ($role) {
            GroupRole::Organizer => 0,
            GroupRole::CoOrganizer => 1,
            GroupRole::Member => 2,
        };
    }

    #[Override]
    public function replaceMember(string $member, string $replacement): int
    {
        $changed = 0;

        foreach ([$this->groups, ...$this->memberships] as $rows) {
            foreach ($rows as $row) {
                if ($row->replaceMember($member, $replacement)) {
                    ++$changed;
                }
            }
        }

        return $changed;
    }
}
