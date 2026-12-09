<?php

declare(strict_types=1);

namespace Phil\UserLists;

use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\Exception\ListLimitReached;
use Phil\UserLists\Exception\ListNotFound;

/**
 * The lists and their members in memory, for tests and scripts: they last as long as the object.
 */
final class InMemoryUserListsStore implements UserListsStoreInterface
{
    /** @var array<string, UserList> by identifier, in the order they were made */
    private array $lists = [];

    /** @var array<string, array<string, string>> by list, then by member, in the order they were put on it */
    private array $members = [];

    public function find(string $list): ?UserList
    {
        return $this->lists[$list] ?? null;
    }

    public function add(UserList $list, int $maxLists): void
    {
        if (\count($this->listsOf($list->owner)) >= $maxLists) {
            throw ListLimitReached::lists($list->owner, $maxLists);
        }

        $this->lists[$list->id] = $list;
    }

    public function update(UserList $list): void
    {
        if (isset($this->lists[$list->id])) {
            $this->lists[$list->id] = $list;
        }
    }

    public function delete(string $list): void
    {
        unset($this->lists[$list], $this->members[$list]);
    }

    public function listsOf(string $owner): array
    {
        return array_values(array_filter($this->lists, static fn (UserList $list): bool => $list->owner === $owner));
    }

    public function addMembers(string $list, array $members, int $maxMembers): array
    {
        if (!isset($this->lists[$list])) {
            throw ListNotFound::for($list);
        }

        $new = array_values(array_diff(array_unique($members), $this->members[$list] ?? []));

        if ([] === $new) {
            return [];
        }

        if (\count($this->members[$list] ?? []) + \count($new) > $maxMembers) {
            throw ListLimitReached::members($list, $maxMembers);
        }

        foreach ($new as $member) {
            $this->members[$list][$member] = $member;
        }

        return $new;
    }

    public function removeMember(string $list, string $member): void
    {
        unset($this->members[$list][$member]);
    }

    public function membersAmong(string $list, array $members): array
    {
        return array_values(array_filter($members, fn (string $member): bool => isset($this->members[$list][$member])));
    }

    public function membersOf(string $list): array
    {
        return array_values($this->members[$list] ?? []);
    }

    public function countMembers(array $lists): array
    {
        $counts = [];

        foreach ($lists as $list) {
            $counts[$list] = \count($this->members[$list] ?? []);
        }

        return $counts;
    }

    public function membersOfLists(array $lists): array
    {
        $found = [];

        foreach ($lists as $list) {
            $found += $this->members[$list] ?? [];
        }

        return array_values($found);
    }

    public function listsContaining(string $owner, string $member): array
    {
        $found = [];

        foreach ($this->listsOf($owner) as $list) {
            if (isset($this->members[$list->id][$member])) {
                $found[] = $list->id;
            }
        }

        return $found;
    }

    public function forget(string $member): void
    {
        foreach ($this->listsOf($member) as $list) {
            $this->delete($list->id);
        }

        foreach (array_keys($this->members) as $list) {
            unset($this->members[$list][$member]);
        }
    }
}
