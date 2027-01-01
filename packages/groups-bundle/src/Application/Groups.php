<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Application;

use Phil\GroupsBundle\Application\Contract\GroupCreationPolicyInterface;
use Phil\GroupsBundle\Domain\Contract\GroupRepositoryInterface;
use Phil\GroupsBundle\Domain\Contract\MeetingRepositoryInterface;
use Phil\GroupsBundle\Domain\Enum\GroupRole;
use Phil\GroupsBundle\Domain\Enum\JoinPolicy;
use Phil\GroupsBundle\Domain\Enum\MembershipChange;
use Phil\GroupsBundle\Domain\Enum\MembershipStatus;
use Phil\GroupsBundle\Domain\Enum\Visibility;
use Phil\GroupsBundle\Domain\Event\GroupCreated;
use Phil\GroupsBundle\Domain\Event\GroupDeleted;
use Phil\GroupsBundle\Domain\Event\GroupOrphaned;
use Phil\GroupsBundle\Domain\Event\MembershipChanged;
use Phil\GroupsBundle\Domain\Exception\ActionNotAllowed;
use Phil\GroupsBundle\Domain\Exception\GroupNotFound;
use Phil\GroupsBundle\Domain\Exception\GroupsExceptionInterface;
use Phil\GroupsBundle\Domain\Exception\LastOrganizer;
use Phil\GroupsBundle\Domain\Exception\MembershipRefused;
use Phil\GroupsBundle\Domain\Exception\SlugTaken;
use Phil\GroupsBundle\Domain\GroupAccess;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\Spaces\Exception\SpacesExceptionInterface;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Stringable;
use Symfony\Component\Uid\Ulid;
use Symfony\Contracts\Translation\TranslatableInterface;

/**
 * Creating, revising and deleting groups, and every change of their memberships: joining, asking, inviting,
 * approving, leaving, removing, changing roles, and forgetting a person.
 *
 * A group keeps at least one organizer. Organizers and co-organizers manage the members; only an organizer revises
 * the group, changes roles or deletes it. Each change is dispatched as a PSR-14 event that carries identifiers only.
 * The service holds no state between calls.
 */
final readonly class Groups
{
    /** The most memberships of one person read at once. */
    public const int MAX_MEMBERSHIPS = 1000;

    /** The most attendance rows of one person read at once. */
    public const int MAX_ATTENDANCE = 1000;

    /** Who created, invited or recorded, once that person is forgotten. */
    public const string DELETED_MEMBER = 'deleted-member';

    /**
     * @param list<string> $defaultModules the modules of the space registry each new group enables, in that order
     */
    public function __construct(
        private GroupRepositoryInterface $groups,
        private MeetingRepositoryInterface $meetings,
        private Spaces $spaces,
        private GroupCreationPolicyInterface $creation,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        private array $defaultModules = [],
    ) {
    }

    /**
     * Creates a group; its creator is its first organizer, and its space enables the default modules. Nothing is kept
     * when one of them fails.
     *
     * @throws ActionNotAllowed         when the creation policy refuses the creator
     * @throws SlugTaken                when another group goes by the slug
     * @throws SpacesExceptionInterface when a default module cannot be enabled
     */
    public function create(string $creator, string $slug, string $name, string $description = '', Visibility $visibility = Visibility::Public, JoinPolicy $joinPolicy = JoinPolicy::Open): Group
    {
        $creator = Identifier::member($creator);
        $refusal = $this->creation->refusal($creator);

        if (null !== $refusal) {
            throw ActionNotAllowed::because(\is_string($refusal) || $refusal instanceof Stringable ? (string) $refusal : 'The creation policy refuses the member.', $refusal instanceof TranslatableInterface ? $refusal : null);
        }

        $now = $this->clock->now();
        $group = new Group(new Ulid()->toBase32(), $slug, $name, $description, $visibility, $joinPolicy, $creator, $now);

        if ($this->groups->findBySlug($group->slug()) instanceof Group) {
            throw SlugTaken::of($group->slug());
        }

        $this->groups->transactional(function () use ($group, $creator, $now): void {
            $this->groups->save($group);
            $this->groups->saveMembership(new Membership($group->id(), $creator, GroupRole::Organizer, MembershipStatus::Active, $now));

            $space = self::space($group->id());

            foreach ($this->defaultModules as $module) {
                $this->spaces->enable($space, $module);
            }
        });

        $this->events?->dispatch(new GroupCreated($group->id(), $creator));

        return $group;
    }

    /**
     * Changes the slug, name, description, visibility or way of joining of a group. Organizers only.
     */
    public function revise(string $groupId, string $by, string $slug, string $name, string $description, Visibility $visibility, JoinPolicy $joinPolicy): Group
    {
        $group = $this->group($groupId);
        $this->organizer($this->groups->membership($group->id(), Identifier::member($by)));
        $other = $this->groups->findBySlug(Identifier::slug($slug));

        if ($other instanceof Group && $other->id() !== $group->id()) {
            throw SlugTaken::of($slug);
        }

        $group->revise($slug, $name, $description, $visibility, $joinPolicy);
        $this->groups->save($group);

        return $group;
    }

    /**
     * Deletes a group with its memberships, its meetings and their attendance, and forgets its space. Organizers only.
     */
    public function delete(string $groupId, string $by): void
    {
        $organizer = $this->change($groupId, function (Group $group) use ($by): Membership {
            $organizer = $this->organizer($this->groups->currentMembership($group->id(), Identifier::member($by)));

            foreach ($this->meetings->ofGroup($group->id(), Meetings::MAX_PER_GROUP) as $meeting) {
                $this->meetings->remove($meeting);
            }

            $this->groups->remove($group);
            $this->spaces->forget(self::space($group->id()));

            return $organizer;
        });
        $this->events?->dispatch(new GroupDeleted($organizer->groupId(), $organizer->member()));
    }

    /**
     * A person joins: at once in an open group or on an invitation, by a request in a group that approves its members.
     * Asking again gives the request already made.
     *
     * @throws GroupNotFound     for a secret group the person was not invited to
     * @throws MembershipRefused when the person is already a member, or the group joins on invitation only
     */
    public function join(string $groupId, string $member): Membership
    {
        $member = Identifier::member($member);
        $group = $this->group($groupId);
        $membership = $this->groups->membership($group->id(), $member);

        if (!GroupAccess::seesCard($group, $membership)) {
            throw GroupNotFound::named($groupId);
        }

        if ($membership instanceof Membership) {
            return match ($membership->status()) {
                MembershipStatus::Active => throw MembershipRefused::because('The person is already a member of the group.'),
                MembershipStatus::Requested => $membership,
                MembershipStatus::Invited => $this->activate($membership, MembershipChange::Joined, null),
            };
        }

        $now = $this->clock->now();

        return match ($group->joinPolicy()) {
            JoinPolicy::Open => $this->add(new Membership($group->id(), $member, GroupRole::Member, MembershipStatus::Active, $now), MembershipChange::Joined, null),
            JoinPolicy::Request => $this->add(new Membership($group->id(), $member, GroupRole::Member, MembershipStatus::Requested, $now), MembershipChange::Requested, null),
            JoinPolicy::Invitation => throw MembershipRefused::because('The group is joined on invitation only.'),
        };
    }

    /**
     * Invites a person, who joins by `join()`. Inviting a person who asked approves the request. Organizers and
     * co-organizers only.
     */
    public function invite(string $groupId, string $by, string $member): Membership
    {
        $group = $this->group($groupId);
        $by = $this->manager($this->groups->membership($group->id(), Identifier::member($by)))->member();
        $member = Identifier::member($member);
        $membership = $this->groups->membership($group->id(), $member);

        if (!$membership instanceof Membership) {
            return $this->add(new Membership($group->id(), $member, GroupRole::Member, MembershipStatus::Invited, $this->clock->now(), $by), MembershipChange::Invited, $by);
        }

        return match ($membership->status()) {
            MembershipStatus::Active => throw MembershipRefused::because('The person is already a member of the group.'),
            MembershipStatus::Invited => $membership,
            MembershipStatus::Requested => $this->activate($membership, MembershipChange::Approved, $by),
        };
    }

    /**
     * Approves a request. Organizers and co-organizers only.
     */
    public function approve(string $groupId, string $by, string $member): Membership
    {
        $group = $this->group($groupId);
        $by = $this->manager($this->groups->membership($group->id(), Identifier::member($by)))->member();
        $membership = $this->groups->membership($group->id(), Identifier::member($member));

        if (MembershipStatus::Requested !== $membership?->status()) {
            throw MembershipRefused::because('The person has no request waiting in the group.');
        }

        return $this->activate($membership, MembershipChange::Approved, $by);
    }

    /**
     * A person leaves, withdraws a request or declines an invitation. The last organizer stays.
     */
    public function leave(string $groupId, string $member): void
    {
        $membership = $this->change($groupId, function (Group $group) use ($member): Membership {
            $membership = $this->groups->currentMembership($group->id(), Identifier::member($member)) ?? throw MembershipRefused::because('The person has no membership in the group.');
            $this->keepAnOrganizer($membership);
            $this->groups->removeMembership($membership);

            return $membership;
        });
        $this->events?->dispatch(new MembershipChanged($membership->groupId(), $membership->member(), MembershipChange::Left));
    }

    /**
     * Removes a member, declines a request or withdraws an invitation. Organizers and co-organizers only; a
     * co-organizer removes neither an organizer nor another co-organizer, and the last organizer stays.
     */
    public function remove(string $groupId, string $by, string $member): void
    {
        [$membership, $by] = $this->change($groupId, function (Group $group) use ($by, $member): array {
            $manager = $this->manager($this->groups->currentMembership($group->id(), Identifier::member($by)));
            $membership = $this->groups->currentMembership($group->id(), Identifier::member($member)) ?? throw MembershipRefused::because('The person has no membership in the group.');

            if (!$manager->isOrganizer() && $membership->managesMembers()) {
                throw ActionNotAllowed::because('Only an organizer removes an organizer or a co-organizer.');
            }

            $this->keepAnOrganizer($membership);
            $this->groups->removeMembership($membership);

            return [$membership, $manager->member()];
        });
        $this->events?->dispatch(new MembershipChanged($membership->groupId(), $membership->member(), MembershipChange::Removed, $by));
    }

    /**
     * Gives an active member another role. Organizers only; the last organizer does not step down.
     */
    public function changeRole(string $groupId, string $by, string $member, GroupRole $role): Membership
    {
        [$membership, $changed] = $this->change($groupId, function (Group $group) use ($by, $member, $role): array {
            $this->organizer($this->groups->currentMembership($group->id(), Identifier::member($by)));
            $membership = $this->groups->currentMembership($group->id(), Identifier::member($member));

            if (true !== $membership?->isActive()) {
                throw MembershipRefused::because('Only an active member is given a role.');
            }

            if ($role === $membership->role()) {
                return [$membership, false];
            }

            $this->keepAnOrganizer($membership);
            $membership->changeRole($role, $this->clock->now());
            $this->groups->saveMembership($membership);

            return [$membership, true];
        });

        if ($changed) {
            $this->events?->dispatch(new MembershipChanged($membership->groupId(), $membership->member(), MembershipChange::RoleChanged, $by));
        }

        return $membership;
    }

    /**
     * What the groups hold about a person, for an access request: their memberships and the attendance recorded for
     * them, without who invited them or who recorded it.
     *
     * @return array{memberships: list<array<string, mixed>>, attendance: list<array<string, mixed>>}
     */
    public function export(string $member): array
    {
        $member = Identifier::member($member);
        $memberships = [];
        $attendance = [];
        $after = null;

        while ([] !== $rows = $this->groups->membershipsOf($member, self::MAX_MEMBERSHIPS, $after)) {
            foreach ($rows as $membership) {
                $after = $membership->groupId();
                $memberships[] = [
                    'group' => $this->groups->find($after)?->name(),
                    'role' => $membership->role()->value,
                    'status' => $membership->status()->value,
                    'changed_at' => $membership->changedAt()->format(\DATE_ATOM),
                    'joined_at' => $membership->joinedAt()?->format(\DATE_ATOM),
                ];
            }
        }

        while ([] !== $rows = $this->meetings->attendanceOfMember($member, self::MAX_ATTENDANCE, \count($attendance))) {
            foreach ($rows as $row) {
                $attendance[] = [
                    'meeting' => $this->meetings->find($row->meetingId())?->title(),
                    'occurrence' => $row->occurrence(),
                    'present' => $row->isPresent(),
                    'recorded_at' => $row->recordedAt()->format(\DATE_ATOM),
                ];
            }
        }

        return ['memberships' => $memberships, 'attendance' => $attendance];
    }

    /**
     * Removes every membership of a person and everything recorded about the person's attendance, as when the account
     * is deleted, and names {@see DELETED_MEMBER} where the person created a group or a meeting, invited someone or
     * recorded an attendance. Gives the groups left without an organizer, for the administration to take over.
     *
     * @return list<string> the identifiers of the groups orphaned
     */
    public function forgetMember(string $member): array
    {
        $member = Identifier::member($member);
        $orphaned = [];

        while ([] !== $memberships = $this->groups->membershipsOf($member, self::MAX_MEMBERSHIPS)) {
            foreach ($memberships as $membership) {
                [$removed, $leavesNoOrganizer] = $this->forget($membership);

                if ($removed) {
                    $this->events?->dispatch(new MembershipChanged($membership->groupId(), $member, MembershipChange::Forgotten));
                }

                if ($leavesNoOrganizer) {
                    $orphaned[] = $membership->groupId();
                    $this->events?->dispatch(new GroupOrphaned($membership->groupId()));
                }
            }
        }

        $this->meetings->forgetMember($member);
        $this->meetings->replaceMember($member, self::DELETED_MEMBER);

        $this->groups->replaceMember($member, self::DELETED_MEMBER);

        return $orphaned;
    }

    /**
     * The role of an active member, or null for anyone else.
     */
    public function roleOf(string $groupId, string $member): ?GroupRole
    {
        $membership = $this->groups->membership(Identifier::id($groupId, 'group'), Identifier::member($member));

        return true === $membership?->isActive() ? $membership->role() : null;
    }

    /**
     * Whether a person holds a permission of the group's space: only an active member does, through the roles the
     * space gives it.
     */
    public function allows(string $groupId, string $member, string $permission): bool
    {
        $role = $this->roleOf($groupId, $member);

        return $role instanceof GroupRole && $this->spaces->view(self::space($groupId))->allows([$role->value], $permission);
    }

    /**
     * The space of a group in the registry of modules.
     */
    public static function space(string $groupId): SpaceRef
    {
        return new SpaceRef(GroupModules::KIND, $groupId);
    }

    private function group(string $groupId): Group
    {
        return $this->groups->find(Identifier::id($groupId, 'group')) ?? throw GroupNotFound::named($groupId);
    }

    /**
     * Changes a group alone: another change of it waits, then reads what this one wrote. A refusal comes before any
     * write, and crosses the transaction as a value: thrown inside, it would close the entity manager, which the page
     * that says it still needs.
     *
     * @template T
     *
     * @param callable(Group): T $change
     *
     * @return T
     */
    private function change(string $groupId, callable $change): mixed
    {
        $id = Identifier::id($groupId, 'group');
        $result = $this->groups->transactional(function () use ($id, $groupId, $change): mixed {
            try {
                return $change($this->groups->lock($id) ?? throw GroupNotFound::named($groupId));
            } catch (GroupsExceptionInterface $groupsException) {
                return $groupsException;
            }
        });

        if ($result instanceof GroupsExceptionInterface) {
            throw $result;
        }

        return $result;
    }

    /**
     * Removes the membership of a person forgotten, even when its group is gone.
     *
     * @return array{bool, bool} whether this call removed it, and whether the group has no organizer left since
     */
    private function forget(Membership $read): array
    {
        return $this->groups->transactional(function () use ($read): array {
            $group = $this->groups->lock($read->groupId());
            $current = $this->groups->currentMembership($read->groupId(), $read->member());
            // Removed under the object read too: a listing that still gives it would never end.
            $this->groups->removeMembership($current ?? $read);

            return [
                $current instanceof Membership,
                $group instanceof Group && true === $current?->isOrganizer() && 0 === $this->groups->countOrganizers($group->id()),
            ];
        });
    }

    private function manager(?Membership $membership): Membership
    {
        if (true !== $membership?->managesMembers()) {
            throw ActionNotAllowed::because('Only an organizer or a co-organizer manages the members of the group.');
        }

        return $membership;
    }

    private function organizer(?Membership $membership): Membership
    {
        if (true !== $membership?->isOrganizer()) {
            throw ActionNotAllowed::because('Only an organizer of the group does that.');
        }

        return $membership;
    }

    private function keepAnOrganizer(Membership $membership): void
    {
        if ($membership->isOrganizer() && $this->groups->countOrganizers($membership->groupId()) < 2) {
            throw LastOrganizer::of($membership->groupId());
        }
    }

    private function add(Membership $membership, MembershipChange $change, ?string $by): Membership
    {
        $this->groups->saveMembership($membership);
        $this->events?->dispatch(new MembershipChanged($membership->groupId(), $membership->member(), $change, $by));

        return $membership;
    }

    private function activate(Membership $membership, MembershipChange $change, ?string $by): Membership
    {
        $membership->activate($this->clock->now());

        return $this->add($membership, $change, $by);
    }
}
