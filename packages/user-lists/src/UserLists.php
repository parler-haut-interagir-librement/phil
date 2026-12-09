<?php

declare(strict_types=1);

namespace Phil\UserLists;

use Phil\UserLists\Contract\MembershipPolicyInterface;
use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\Event\ListCreated;
use Phil\UserLists\Event\ListDeleted;
use Phil\UserLists\Event\ListUpdated;
use Phil\UserLists\Event\MemberAdded;
use Phil\UserLists\Event\MemberRemoved;
use Phil\UserLists\Exception\InvalidUserList;
use Phil\UserLists\Exception\ListLimitReached;
use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\Exception\MemberRefused;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Uid\Ulid;

/**
 * The lists of members one member keeps: players to invite, friends whose posts to read apart, a group to write to.
 *
 * A list is private unless its owner shares it; a member put on a list is never told. The owner alone changes a list.
 * A feature reads a list three ways: its members, for a feed composed from them (`members()`); the recipients of an
 * invitation or a group conversation (`recipientsOf()`); and the members whose posts leave the home feed because they
 * are on an exclusive list (`exclusiveMembersOf()`).
 *
 * The service holds no state between calls: one instance serves every request of a worker.
 */
final readonly class UserLists
{
    /** The most lists one member keeps. */
    public const int MAX_LISTS = 100;

    /** The most members one list holds. */
    public const int MAX_MEMBERS = 5000;

    /** The most members one call adds. */
    public const int MAX_BATCH = 100;

    private MembershipPolicyInterface $policy;

    public function __construct(
        private UserListsStoreInterface $store,
        private ClockInterface $clock,
        private ?EventDispatcherInterface $events = null,
        ?MembershipPolicyInterface $policy = null,
    ) {
        $this->policy = $policy ?? new AnyMemberPolicy();
    }

    /**
     * Makes a list for the owner.
     *
     * @throws ListLimitReached when the owner keeps `MAX_LISTS` lists already
     */
    public function create(string $owner, ListDefinition $definition): UserList
    {
        $owner = Identifier::member($owner);
        $now = $this->clock->now();
        $list = new UserList(new Ulid()->toBase32(), $owner, $definition, $now, $now);
        $this->store->add($list, self::MAX_LISTS);
        $this->events?->dispatch(new ListCreated($owner, $list->id));

        return $list;
    }

    /**
     * Replaces the title, description, visibility and settings of one of the owner's lists; its members stay.
     *
     * @throws ListNotFound when the owner has no such list
     */
    public function update(string $owner, string $list, ListDefinition $definition): UserList
    {
        $updated = $this->owned($owner, $list)->withDefinition($definition, $this->clock->now());
        $this->store->update($updated);
        $this->events?->dispatch(new ListUpdated($updated->owner, $updated->id));

        return $updated;
    }

    /**
     * Deletes one of the owner's lists and its memberships, and says whether there was one.
     */
    public function delete(string $owner, string $list): bool
    {
        $found = $this->findOwned($owner, $list);

        if (!$found instanceof UserList) {
            return false;
        }

        $this->store->delete($found->id);
        $this->events?->dispatch(new ListDeleted($found->owner, $found->id));

        return true;
    }

    /**
     * A list as the viewer may see it: one of their own, or a shared one. Nobody signed in is a null viewer.
     *
     * @throws ListNotFound when there is no such list, or it is someone else's private list
     */
    public function get(?string $viewer, string $list): UserList
    {
        $found = $this->store->find(Identifier::list($list));

        if (!$found instanceof UserList || !$found->isVisibleTo(null === $viewer ? null : Identifier::member($viewer))) {
            throw ListNotFound::for($list);
        }

        return $found;
    }

    /**
     * The owner's lists, in the order they were made: for their settings page.
     *
     * @return list<UserList>
     */
    public function listsOf(string $owner): array
    {
        return $this->store->listsOf(Identifier::member($owner));
    }

    /**
     * The lists a member shared, in the order they were made: what others see on the member's profile.
     *
     * @return list<UserList>
     */
    public function sharedListsOf(string $owner): array
    {
        return array_values(array_filter($this->listsOf($owner), static fn (UserList $list): bool => $list->isShared()));
    }

    /**
     * How many members each of the owner's lists holds, by list identifier, in one read.
     *
     * @return array<string, int>
     */
    public function memberCounts(string $owner): array
    {
        $ids = array_map(static fn (UserList $list): string => $list->id, $this->listsOf($owner));

        return [] === $ids ? [] : $this->store->countMembers($ids);
    }

    /**
     * Puts a member on one of the owner's lists, and says whether they were not on it yet.
     *
     * @throws ListNotFound     when the owner has no such list
     * @throws InvalidUserList  when the owner puts themselves on their list
     * @throws MemberRefused    when the membership policy refuses the member
     * @throws ListLimitReached when the list holds `MAX_MEMBERS` members already
     */
    public function add(string $owner, string $list, string $member): bool
    {
        return 1 === $this->addMany($owner, $list, [$member]);
    }

    /**
     * Puts up to `MAX_BATCH` members on one of the owner's lists at once, all or none, and says how many it put on: those
     * not on it yet. A member named twice counts once.
     *
     * @param list<string> $members
     *
     * @throws ListNotFound     when the owner has no such list, or it was deleted meanwhile
     * @throws InvalidUserList  when a member is not an identifier, or is the owner
     * @throws MemberRefused    when the membership policy refuses one of the members
     * @throws ListLimitReached when the call names more than `MAX_BATCH` members, or the list would hold more than
     *                          `MAX_MEMBERS`
     */
    public function addMany(string $owner, string $list, array $members): int
    {
        if (\count($members) > self::MAX_BATCH) {
            throw ListLimitReached::batch(self::MAX_BATCH);
        }

        $found = $this->owned($owner, $list);
        $members = array_values(array_unique(array_map(Identifier::member(...), $members)));

        if (\in_array($found->owner, $members, true)) {
            throw InvalidUserList::because('A member does not put themselves on their own list.');
        }

        $new = array_values(array_diff($members, $this->store->membersAmong($found->id, $members)));

        if ([] === $new) {
            return 0;
        }

        foreach ($new as $member) {
            if (!$this->policy->mayAdd($found->owner, $member)) {
                throw MemberRefused::for($member);
            }
        }

        // Another request may have put some of them on meanwhile: the store says which it put on.
        $added = $this->store->addMembers($found->id, $new, self::MAX_MEMBERS);

        foreach ($added as $member) {
            $this->events?->dispatch(new MemberAdded($found->owner, $found->id, $member));
        }

        return \count($added);
    }

    /**
     * Takes a member off one of the owner's lists, and says whether they were on it.
     *
     * @throws ListNotFound when the owner has no such list
     */
    public function remove(string $owner, string $list, string $member): bool
    {
        $found = $this->owned($owner, $list);
        $member = Identifier::member($member);

        if ([] === $this->store->membersAmong($found->id, [$member])) {
            return false;
        }

        $this->store->removeMember($found->id, $member);
        $this->events?->dispatch(new MemberRemoved($found->owner, $found->id, $member));

        return true;
    }

    /**
     * The members of a list the viewer may see, in the order they were put on it: the sources of the list's feed.
     *
     * @return list<string>
     *
     * @throws ListNotFound when there is no such list, or it is someone else's private list
     */
    public function members(?string $viewer, string $list): array
    {
        return $this->store->membersOf($this->get($viewer, $list)->id);
    }

    /**
     * The recipients an owner names by one of their lists, for an invitation or a group conversation: its members, the
     * owner never among them. Only the owner uses their list this way, shared or not.
     *
     * @return list<string>
     *
     * @throws ListNotFound when the owner has no such list
     */
    public function recipientsOf(string $owner, string $list): array
    {
        return $this->store->membersOf($this->owned($owner, $list)->id);
    }

    /**
     * The owner's lists the member is on, in the order they were made: the boxes ticked beside a member's name.
     *
     * @return list<UserList>
     */
    public function listsContaining(string $owner, string $member): array
    {
        $ids = $this->store->listsContaining(Identifier::member($owner), Identifier::member($member));

        return array_values(array_filter($this->listsOf($owner), static fn (UserList $list): bool => \in_array($list->id, $ids, true)));
    }

    /**
     * The members whose posts leave the owner's home feed because they are on one of the owner's exclusive lists, each
     * once: they are read in those lists' feeds instead.
     *
     * @return list<string>
     */
    public function exclusiveMembersOf(string $owner): array
    {
        $ids = [];

        foreach ($this->listsOf($owner) as $list) {
            if ($list->definition->exclusive) {
                $ids[] = $list->id;
            }
        }

        return [] === $ids ? [] : $this->store->membersOfLists($ids);
    }

    /**
     * The owner's lists and their members, for the export of their data.
     *
     * @return list<array{id: string, created_at: string, updated_at: string, title: string, description: string, visibility: string, exclusive: bool, replies_policy: string, members: list<string>}>
     */
    public function exportOf(string $owner): array
    {
        return array_map(
            fn (UserList $list): array => $list->toArray() + ['members' => $this->store->membersOf($list->id)],
            $this->listsOf($owner),
        );
    }

    /**
     * Erases a member: the lists they own, with their members, and their place on everyone's lists. Nothing is
     * dispatched.
     */
    public function forgetMember(string $member): void
    {
        $this->store->forget(Identifier::member($member));
    }

    private function owned(string $owner, string $list): UserList
    {
        return $this->findOwned($owner, $list) ?? throw ListNotFound::for($list);
    }

    private function findOwned(string $owner, string $list): ?UserList
    {
        $owner = Identifier::member($owner);
        $found = $this->store->find(Identifier::list($list));

        return $found instanceof UserList && $found->owner === $owner ? $found : null;
    }
}
