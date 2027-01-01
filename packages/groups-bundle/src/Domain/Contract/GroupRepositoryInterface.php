<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Contract;

use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;

/**
 * Where the groups and their memberships are kept. Each write is saved when the method returns.
 */
interface GroupRepositoryInterface
{
    /**
     * Runs the work in one transaction: all it writes is kept, or nothing when it throws. A refusal the caller goes on
     * from is returned, not thrown: a store may be unusable after an exception.
     *
     * @template T
     *
     * @param callable(): T $work
     *
     * @return T
     */
    public function transactional(callable $work): mixed;

    /**
     * The group as the store holds it now, held until the transaction ends: another change that locks it waits. Null
     * when it is gone. Call it first in `transactional()`.
     */
    public function lock(string $id): ?Group;

    public function find(string $id): ?Group;

    public function findBySlug(string $slug): ?Group;

    public function save(Group $group): void;

    /** Removes the group and every membership of it. */
    public function remove(Group $group): void;

    /**
     * The groups the directory lists — public and private — by name.
     *
     * @return list<Group>
     */
    public function listed(int $limit, int $offset): array;

    public function membership(string $groupId, string $member): ?Membership;

    /** The membership as the store holds it now, even when it was read before. */
    public function currentMembership(string $groupId, string $member): ?Membership;

    public function saveMembership(Membership $membership): void;

    public function removeMembership(Membership $membership): void;

    /**
     * The active members of a group, organizers first, then by the date they joined.
     *
     * @return list<Membership>
     */
    public function members(string $groupId, int $limit, int $offset): array;

    /**
     * The requests waiting for approval, oldest first.
     *
     * @return list<Membership>
     */
    public function requests(string $groupId, int $limit, int $offset): array;

    public function countMembers(string $groupId): int;

    /** The number of active organizers of a group. */
    public function countOrganizers(string $groupId): int;

    /**
     * Every membership of a person, in any state, at most so many, by group, from the one after `$after`.
     *
     * @return list<Membership>
     */
    public function membershipsOf(string $member, int $limit, ?string $after = null): array;

    /**
     * Names someone else wherever a person created a group or invited a member; returns how many rows changed. The
     * objects read before may be detached: read them again.
     */
    public function replaceMember(string $member, string $replacement): int;
}
