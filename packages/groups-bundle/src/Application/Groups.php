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
use Phil\GroupsBundle\Domain\Exception\LastOrganizer;
use Phil\GroupsBundle\Domain\Exception\MembershipRefused;
use Phil\GroupsBundle\Domain\Exception\SlugTaken;
use Phil\GroupsBundle\Domain\GroupAccess;
use Phil\GroupsBundle\Domain\Identifier;
use Phil\GroupsBundle\Domain\Model\Group;
use Phil\GroupsBundle\Domain\Model\Membership;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\Spaces;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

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
     * Creates a group; its creator is its first organizer, and its space enables the default modules.
     *
     * @throws ActionNotAllowed when the creation policy refuses the creator
     * @throws SlugTaken        when another group goes by the slug
     */
    public function create(string $creator, string $slug, string $name, string $description = '', Visibility $visibility = Visibility::Public, JoinPolicy $joinPolicy = JoinPolicy::Open): Group
    {
        $creator = Identifier::member($creator);
        $refusal = $this->creation->refusal($creator);

        if (null !== $refusal) {
            throw ActionNotAllowed::because($refusal);
        }

        $now = $this->clock->now();
        $group = new Group(new Ulid()->toBase32(), $slug, $name, $description, $visibility, $joinPolicy, $creator, $now);

        if ($this->groups->findBySlug($group->slug()) instanceof Group) {
            throw SlugTaken::of($group->slug());
        }

        $this->groups->save($group);
        $this->groups->saveMembership(new Membership($group->id(), $creator, GroupRole::Organizer, MembershipStatus::Active, $now));

        $space = self::space($group->id());

        foreach ($this->defaultModules as $module) {
            $this->spaces->enable($space, $module);
        }

        $this->events?->dispatch(new GroupCreated($group->id(), $creator));

        return $group;
    }

    /**
     * Changes the slug, name, description, visibility or way of joining of a group. Organizers only.
     */
    public function revise(string $groupId, string $by, string $slug, string $name, string $description, Visibility $visibility, JoinPolicy $joinPolicy): Group
    {
        $group = $this->group($groupId);
        $this->organizer($group, $by);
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
        $group = $this->group($groupId);
        $by = $this->organizer($group, $by)->member();

        foreach ($this->meetings->ofGroup($group->id(), Meetings::MAX_PER_GROUP) as $meeting) {
            $this->meetings->remove($meeting);
        }

        $this->groups->remove($group);
        $this->spaces->forget(self::space($group->id()));
        $this->events?->dispatch(new GroupDeleted($group->id(), $by));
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
        $by = $this->manager($group, $by)->member();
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
        $by = $this->manager($group, $by)->member();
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
        $group = $this->group($groupId);
        $membership = $this->groups->membership($group->id(), Identifier::member($member));

        if (!$membership instanceof Membership) {
            throw MembershipRefused::because('The person has no membership in the group.');
        }

        $this->keepAnOrganizer($membership);
        $this->groups->removeMembership($membership);
        $this->events?->dispatch(new MembershipChanged($group->id(), $membership->member(), MembershipChange::Left));
    }

    /**
     * Removes a member, declines a request or withdraws an invitation. Organizers and co-organizers only; a
     * co-organizer removes neither an organizer nor another co-organizer, and the last organizer stays.
     */
    public function remove(string $groupId, string $by, string $member): void
    {
        $group = $this->group($groupId);
        $manager = $this->manager($group, $by);
        $membership = $this->groups->membership($group->id(), Identifier::member($member));

        if (!$membership instanceof Membership) {
            throw MembershipRefused::because('The person has no membership in the group.');
        }

        if (!$manager->isOrganizer() && $membership->managesMembers()) {
            throw ActionNotAllowed::because('Only an organizer removes an organizer or a co-organizer.');
        }

        $this->keepAnOrganizer($membership);
        $this->groups->removeMembership($membership);
        $this->events?->dispatch(new MembershipChanged($group->id(), $membership->member(), MembershipChange::Removed, $manager->member()));
    }

    /**
     * Gives an active member another role. Organizers only; the last organizer does not step down.
     */
    public function changeRole(string $groupId, string $by, string $member, GroupRole $role): Membership
    {
        $group = $this->group($groupId);
        $by = $this->organizer($group, $by)->member();
        $membership = $this->groups->membership($group->id(), Identifier::member($member));

        if (true !== $membership?->isActive()) {
            throw MembershipRefused::because('Only an active member is given a role.');
        }

        if ($role === $membership->role()) {
            return $membership;
        }

        $this->keepAnOrganizer($membership);
        $membership->changeRole($role, $this->clock->now());
        $this->groups->saveMembership($membership);
        $this->events?->dispatch(new MembershipChanged($group->id(), $membership->member(), MembershipChange::RoleChanged, $by));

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
                $this->groups->removeMembership($membership);
                $this->events?->dispatch(new MembershipChanged($membership->groupId(), $member, MembershipChange::Forgotten));

                if ($membership->isOrganizer() && 0 === $this->groups->countOrganizers($membership->groupId())) {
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

    private function manager(Group $group, string $member): Membership
    {
        $membership = $this->groups->membership($group->id(), Identifier::member($member));

        if (true !== $membership?->managesMembers()) {
            throw ActionNotAllowed::because('Only an organizer or a co-organizer manages the members of the group.');
        }

        return $membership;
    }

    private function organizer(Group $group, string $member): Membership
    {
        $membership = $this->groups->membership($group->id(), Identifier::member($member));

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
