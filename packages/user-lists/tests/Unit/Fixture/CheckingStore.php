<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit\Fixture;

use LogicException;
use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\UserList;

/**
 * The in-memory store, checking that the library gives it lists, as the interface asks, keeping every write of members
 * it receives, and reading stale on demand.
 */
final class CheckingStore implements UserListsStoreInterface
{
    /** @var list<array{string, list<string>}> */
    public array $added = [];

    /** Whether the members already on a list read as none, as read before another request wrote them. */
    public bool $staleReads = false;

    private readonly InMemoryUserListsStore $store;

    public function __construct()
    {
        $this->store = new InMemoryUserListsStore();
    }

    public function find(string $list): ?UserList
    {
        return $this->store->find($list);
    }

    public function add(UserList $list, int $maxLists): void
    {
        $this->store->add($list, $maxLists);
    }

    public function update(UserList $list): void
    {
        $this->store->update($list);
    }

    public function delete(string $list): void
    {
        $this->store->delete($list);
    }

    public function listsOf(string $owner): array
    {
        return $this->store->listsOf($owner);
    }

    public function addMembers(string $list, array $members, int $maxMembers): array
    {
        $this->lists($members);
        $this->added[] = [$list, $members];

        return $this->store->addMembers($list, $members, $maxMembers);
    }

    public function removeMember(string $list, string $member): void
    {
        $this->store->removeMember($list, $member);
    }

    public function membersAmong(string $list, array $members): array
    {
        $this->lists($members);

        return $this->staleReads ? [] : $this->store->membersAmong($list, $members);
    }

    public function membersOf(string $list): array
    {
        return $this->store->membersOf($list);
    }

    public function countMembers(array $lists): array
    {
        $this->lists($lists);

        return $this->store->countMembers($lists);
    }

    public function membersOfLists(array $lists): array
    {
        $this->lists($lists);

        return $this->store->membersOfLists($lists);
    }

    public function listsContaining(string $owner, string $member): array
    {
        return $this->store->listsContaining($owner, $member);
    }

    public function forget(string $member): void
    {
        $this->store->forget($member);
    }

    /**
     * A store may bind each list as the parameters of one query: the keys follow one another from zero.
     *
     * @param array<array-key, mixed> $list
     */
    private function lists(array $list): void
    {
        if (!array_is_list($list)) {
            throw new LogicException('The store was given an array that is not a list.');
        }
    }
}
