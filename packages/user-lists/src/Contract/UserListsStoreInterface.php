<?php

declare(strict_types=1);

namespace Phil\UserLists\Contract;

use Phil\UserLists\Exception\ListLimitReached;
use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\UserList;

/**
 * Where the lists and their members are kept. A member is on a list once at most; the library checks every identifier
 * before it calls the store.
 *
 * The store holds the bounds itself: it counts and writes as one step, so that two requests at once never take an owner
 * past their lists or a list past its members.
 */
interface UserListsStoreInterface
{
    public function find(string $list): ?UserList;

    /**
     * Records a new list, unless its owner keeps `$maxLists` lists already.
     *
     * @throws ListLimitReached
     */
    public function add(UserList $list, int $maxLists): void;

    /**
     * Records the new definition of a list; its members stay, and a list deleted meanwhile stays deleted.
     */
    public function update(UserList $list): void;

    /**
     * Removes a list and its members.
     */
    public function delete(string $list): void;

    /**
     * The member's lists, in the order they were made.
     *
     * @return list<UserList>
     */
    public function listsOf(string $owner): array;

    /**
     * Puts last on a list those of these members not on it yet, unless the list would then hold more than
     * `$maxMembers`, and gives them back in that order.
     *
     * @param list<string> $members
     *
     * @return list<string>
     *
     * @throws ListNotFound     when the list is gone
     * @throws ListLimitReached
     */
    public function addMembers(string $list, array $members, int $maxMembers): array;

    public function removeMember(string $list, string $member): void;

    /**
     * Which of these members are on the list already.
     *
     * @param list<string> $members
     *
     * @return list<string>
     */
    public function membersAmong(string $list, array $members): array;

    /**
     * The members of a list, in the order they were put on it.
     *
     * @return list<string>
     */
    public function membersOf(string $list): array;

    /**
     * How many members each of these lists holds, by list identifier; a list without members counts 0.
     *
     * @param list<string> $lists
     *
     * @return array<string, int>
     */
    public function countMembers(array $lists): array;

    /**
     * The members of these lists, each once, in no set order.
     *
     * @param list<string> $lists
     *
     * @return list<string>
     */
    public function membersOfLists(array $lists): array;

    /**
     * The identifiers of the owner's lists the member is on.
     *
     * @return list<string>
     */
    public function listsContaining(string $owner, string $member): array;

    /**
     * Removes every list the member owns, with their members, and takes the member off every list they are on.
     */
    public function forget(string $member): void;
}
