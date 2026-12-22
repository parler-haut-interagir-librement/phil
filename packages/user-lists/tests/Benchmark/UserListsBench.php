<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Benchmark;

use Phil\Bench\Attribute\Groups;
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\UserLists;
use Symfony\Component\Clock\MockClock;

/**
 * What a member's pages ask most, over the in-memory store, so that the library's own work shows: a full list of 5 000
 * members read for its feed, a hundred members checked and put on a new list at once, the lists a member is on among a
 * hundred, and the members of fifty exclusive lists gathered for the home feed.
 */
#[Groups('user-lists')]
final readonly class UserListsBench
{
    private UserLists $lists;

    private string $full;

    /** @var list<string> */
    private array $batch;

    public function __construct()
    {
        $this->lists = new UserLists(new InMemoryUserListsStore(), new MockClock('2026-12-04 10:00:00'));
        $this->full = $this->lists->create('owner', new ListDefinition('Full'))->id;

        for ($chunk = 0; $chunk < 50; ++$chunk) {
            $this->lists->addMany('owner', $this->full, array_map(static fn (int $i): string => 'member-'.($chunk * 100 + $i), range(1, 100)));
        }

        // 98 more lists, half of them exclusive, each holding 50 members of the full one.
        for ($list = 1; $list <= 98; ++$list) {
            $id = $this->lists->create('owner', new ListDefinition('List '.$list, exclusive: 0 === $list % 2))->id;
            $this->lists->addMany('owner', $id, array_map(static fn (int $i): string => 'member-'.(($list * 50 + $i) % 5000), range(1, 50)));
            $this->lists->addMany('owner', $id, array_map(static fn (int $i): string => 'member-'.(($list * 50 + 50 + $i) % 5000), range(1, 50)));
        }

        $this->batch = array_map(static fn (int $i): string => 'new-'.$i, range(1, 100));
    }

    public function benchReadAFullList(): void
    {
        $this->lists->members('owner', $this->full);
    }

    public function benchAddAHundredMembers(): void
    {
        // A list of another member, made, filled and deleted each time, so that every member is new to it.
        $list = $this->lists->create('other', new ListDefinition('Invitations'))->id;
        $this->lists->addMany('other', $list, $this->batch);
        $this->lists->delete('other', $list);
    }

    public function benchListsContainingAMember(): void
    {
        $this->lists->listsContaining('owner', 'member-2500');
    }

    public function benchExclusiveMembers(): void
    {
        $this->lists->exclusiveMembersOf('owner');
    }
}
