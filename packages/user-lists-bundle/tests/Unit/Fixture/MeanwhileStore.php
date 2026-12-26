<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Tests\Unit\Fixture;

use Closure;
use Override;
use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\UserList;

/**
 * The store in memory, where another request may pass just before a call: `before('add', …)` runs once, before the next
 * call of that method.
 */
final class MeanwhileStore implements UserListsStoreInterface
{
    /** @var array<string, array{int, Closure(InMemoryUserListsStore): void}> */
    private array $others = [];

    public function __construct(
        private readonly InMemoryUserListsStore $store = new InMemoryUserListsStore(),
    ) {
    }

    /**
     * @param Closure(InMemoryUserListsStore): void $other
     * @param int                                   $calls how many calls of the method pass first
     */
    public function before(string $method, Closure $other, int $calls = 0): void
    {
        $this->others[$method] = [$calls, $other];
    }

    #[Override]
    public function find(string $list): ?UserList
    {
        return $this->after(__FUNCTION__)->find($list);
    }

    #[Override]
    public function add(UserList $list, int $maxLists): void
    {
        $this->after(__FUNCTION__)->add($list, $maxLists);
    }

    #[Override]
    public function update(UserList $list): void
    {
        $this->after(__FUNCTION__)->update($list);
    }

    #[Override]
    public function delete(string $list): void
    {
        $this->after(__FUNCTION__)->delete($list);
    }

    #[Override]
    public function listsOf(string $owner): array
    {
        return $this->after(__FUNCTION__)->listsOf($owner);
    }

    #[Override]
    public function addMembers(string $list, array $members, int $maxMembers): array
    {
        return $this->after(__FUNCTION__)->addMembers($list, $members, $maxMembers);
    }

    #[Override]
    public function removeMember(string $list, string $member): void
    {
        $this->after(__FUNCTION__)->removeMember($list, $member);
    }

    #[Override]
    public function membersAmong(string $list, array $members): array
    {
        return $this->after(__FUNCTION__)->membersAmong($list, $members);
    }

    #[Override]
    public function membersOf(string $list): array
    {
        return $this->after(__FUNCTION__)->membersOf($list);
    }

    #[Override]
    public function countMembers(array $lists): array
    {
        return $this->after(__FUNCTION__)->countMembers($lists);
    }

    #[Override]
    public function membersOfLists(array $lists): array
    {
        return $this->after(__FUNCTION__)->membersOfLists($lists);
    }

    #[Override]
    public function listsContaining(string $owner, string $member): array
    {
        return $this->after(__FUNCTION__)->listsContaining($owner, $member);
    }

    #[Override]
    public function forget(string $member): void
    {
        $this->after(__FUNCTION__)->forget($member);
    }

    private function after(string $method): InMemoryUserListsStore
    {
        if (isset($this->others[$method])) {
            [$calls, $other] = $this->others[$method];

            if (0 === $calls) {
                unset($this->others[$method]);
                $other($this->store);
            } else {
                $this->others[$method][0] = $calls - 1;
            }
        }

        return $this->store;
    }
}
