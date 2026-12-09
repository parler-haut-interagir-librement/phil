<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit;

use DateTimeImmutable;
use Phil\UserLists\Contract\UserListsStoreInterface;
use Phil\UserLists\Exception\ListLimitReached;
use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\RepliesPolicy;
use Phil\UserLists\UserList;
use Phil\UserLists\Visibility;
use PHPUnit\Framework\TestCase;

/**
 * What every store keeps of the contract, run against each of them.
 */
abstract class StoreTestCase extends TestCase
{
    abstract protected function store(): UserListsStoreInterface;

    public function testAListIsAddedUpdatedAndDeleted(): void
    {
        $store = $this->store();
        $list = $this->list('L1', 'ada');
        $store->add($list, 100);
        $store->addMembers('L1', ['bob'], 100);

        self::assertEquals($list, $store->find('L1'));
        self::assertNull($store->find('L2'));

        $renamed = $list->withDefinition(new ListDefinition('Friends', "Line one\nline two", Visibility::Shared, true, RepliesPolicy::None), new DateTimeImmutable('2026-12-05 08:30:00 UTC'));
        $store->update($renamed);

        self::assertEquals($renamed, $store->find('L1'));
        self::assertSame(['bob'], $store->membersOf('L1'));

        $store->delete('L1');

        self::assertNull($store->find('L1'));
        self::assertSame([], $store->membersOf('L1'));
    }

    public function testAListDeletedStaysDeletedWhenItIsUpdated(): void
    {
        $store = $this->store();
        $list = $this->list('L1', 'ada');
        $store->add($list, 100);
        $store->delete('L1');

        $store->update($list->withDefinition(new ListDefinition('Friends'), new DateTimeImmutable('2026-12-05 08:30:00 UTC')));

        self::assertNull($store->find('L1'));
        self::assertSame([], $store->listsOf('ada'));
    }

    public function testTheListsOfAnOwnerComeInTheOrderTheyWereMade(): void
    {
        $store = $this->store();
        // Lists made within the same second follow their identifiers, which a ULID orders by time.
        $first = $this->list('L1', 'ada', '2026-12-04 09:00:00');
        $other = $this->list('L2', 'bob');
        $second = $this->list('L3', 'ada', '2026-12-04 09:30:00');
        $third = $this->list('L4', 'ada', '2026-12-04 09:30:00');
        $store->add($first, 100);
        $store->add($other, 100);
        $store->add($second, 100);
        $store->add($third, 100);

        self::assertEquals([$first, $second, $third], $store->listsOf('ada'));
        self::assertEquals([$other], $store->listsOf('bob'));
        self::assertSame([], $store->listsOf('carol'));
    }

    public function testAnOwnerKeepsNoMoreListsThanTheBound(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 2);
        $store->add($this->list('L2', 'ada'), 2);
        $store->add($this->list('L3', 'bob'), 2);

        try {
            $store->add($this->list('L4', 'ada'), 2);
            self::fail('A third list is past the bound.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame('The member "ada" keeps 2 lists, the most one member keeps: delete one first.', $listLimitReached->getMessage());
        }

        self::assertNull($store->find('L4'));
        self::assertCount(2, $store->listsOf('ada'));

        $store->delete('L1');
        $store->add($this->list('L4', 'ada'), 2);

        self::assertNotNull($store->find('L4'));
    }

    public function testMembersComeInTheOrderTheyWerePutOnTheListEachOnce(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 100);
        $store->add($this->list('L2', 'ada'), 100);

        self::assertSame(['bob', 'carol'], $store->addMembers('L1', ['bob', 'carol', 'bob'], 100));
        self::assertSame(['dave'], $store->addMembers('L1', ['dave', 'bob'], 100));
        self::assertSame([], $store->addMembers('L1', ['carol'], 100));
        self::assertSame(['bob', 'carol', 'dave'], $store->membersOf('L1'));
        self::assertSame(['carol', 'bob'], $store->membersAmong('L1', ['carol', 'erin', 'bob']));
        self::assertSame([], $store->membersAmong('L2', ['bob']));
        self::assertSame([], $store->membersAmong('L1', []));

        $store->removeMember('L1', 'carol');
        $store->removeMember('L1', 'erin');

        self::assertSame(['bob', 'dave'], $store->membersOf('L1'));
        self::assertSame(['carol'], $store->addMembers('L1', ['carol'], 100));
        self::assertSame(['bob', 'dave', 'carol'], $store->membersOf('L1'));
    }

    public function testMembersDifferingByCaseOrAccentAreTwo(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 100);

        self::assertSame(['bob', 'Bob', 'zoé', 'zoe'], $store->addMembers('L1', ['bob', 'Bob', 'zoé', 'zoe'], 100));
        self::assertSame(['Bob'], $store->membersAmong('L1', ['Bob', 'BOB']));
        self::assertCount(1, $store->listsContaining('ada', 'zoé'));
        self::assertSame([], $store->listsContaining('ada', 'ZOÉ'));
    }

    public function testAListHoldsNoMoreMembersThanTheBoundAllOrNone(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 100);
        $store->addMembers('L1', ['bob', 'carol'], 3);

        try {
            $store->addMembers('L1', ['bob', 'dave', 'erin'], 3);
            self::fail('Four members are past the bound.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame('The list "L1" would hold more than 3 members, the most one list holds.', $listLimitReached->getMessage());
        }

        self::assertSame(['bob', 'carol'], $store->membersOf('L1'));
        self::assertSame(['dave'], $store->addMembers('L1', ['carol', 'dave'], 3));
        self::assertSame([], $store->addMembers('L1', ['bob'], 3));
    }

    public function testMembersAlreadyOnAListPastTheBoundAreNoAddition(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 100);
        $store->addMembers('L1', ['bob', 'carol'], 100);

        self::assertSame([], $store->addMembers('L1', ['bob'], 1));
    }

    public function testAnUpdateChangesThatListOnly(): void
    {
        $store = $this->store();
        $first = $this->list('L1', 'ada');
        $second = $this->list('L2', 'ada');
        $store->add($first, 100);
        $store->add($second, 100);

        $store->update($first->withDefinition(new ListDefinition('Renamed'), new DateTimeImmutable('2026-12-05 08:30:00 UTC')));

        self::assertSame('Renamed', $store->find('L1')?->definition->title);
        self::assertEquals($second, $store->find('L2'));
    }

    public function testMembersArePutOnAListThatIsThereOnly(): void
    {
        $store = $this->store();

        $this->expectExceptionObject(ListNotFound::for('L9'));

        $store->addMembers('L9', ['bob'], 100);
    }

    public function testNumericMembersStayStrings(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 100);
        $store->add($this->list('L2', 'ada'), 100);
        $store->addMembers('L1', ['42', '7'], 100);
        $store->addMembers('L2', ['42', '8'], 100);

        self::assertSame(['42', '7'], $store->membersOf('L1'));
        self::assertSame(['42', '7', '8'], $this->sorted($store->membersOfLists(['L1', 'L2'])));
        self::assertSame(['42'], $store->membersAmong('L1', ['42', '8']));
    }

    public function testMembersAreCountedAndGatheredByList(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 100);
        $store->add($this->list('L2', 'ada'), 100);
        $store->addMembers('L1', ['bob', 'carol'], 100);
        $store->addMembers('L2', ['carol', 'dave', 'erin'], 100);

        self::assertSame(['L1' => 2, 'L2' => 3, 'L3' => 0], $store->countMembers(['L1', 'L2', 'L3']));
        self::assertSame([], $store->countMembers([]));
        self::assertSame(['bob', 'carol', 'dave', 'erin'], $this->sorted($store->membersOfLists(['L1', 'L2', 'L3'])));
        self::assertSame([0, 1, 2, 3], array_keys($store->membersOfLists(['L1', 'L2'])));
        self::assertSame([], $store->membersOfLists([]));
    }

    public function testTheListsContainingAMemberAreTheOwnersOnlyInTheOrderTheyWereMade(): void
    {
        $store = $this->store();
        $store->add($this->list('L4', 'ada', '2026-12-04 09:00:00'), 100);
        $store->add($this->list('L2', 'ada'), 100);
        $store->add($this->list('L3', 'carol'), 100);
        $store->add($this->list('L1', 'ada', '2026-12-04 11:00:00'), 100);
        $store->addMembers('L1', ['bob'], 100);
        $store->addMembers('L3', ['bob'], 100);
        $store->addMembers('L4', ['bob'], 100);

        self::assertSame(['L4', 'L1'], $store->listsContaining('ada', 'bob'));
        self::assertSame([], $store->listsContaining('ada', 'dave'));
    }

    public function testAMemberForgottenLosesTheirListsAndTheirPlaces(): void
    {
        $store = $this->store();
        $store->add($this->list('L1', 'ada'), 1);
        $store->add($this->list('L2', 'bob'), 100);
        $store->add($this->list('L3', 'carol'), 100);
        $store->addMembers('L1', ['bob'], 100);
        $store->addMembers('L2', ['ada', 'carol'], 100);
        $store->addMembers('L3', ['ada'], 100);

        $store->forget('ada');

        self::assertNull($store->find('L1'));
        self::assertSame([], $store->listsOf('ada'));
        self::assertSame([], $store->membersOf('L1'));
        self::assertSame(['carol'], $store->membersOf('L2'));
        self::assertSame([], $store->membersOf('L3'));
        self::assertNotNull($store->find('L2'));
        self::assertNotNull($store->find('L3'));

        $store->add($this->list('L5', 'ada'), 1);

        self::assertNotNull($store->find('L5'));
    }

    protected function list(string $id, string $owner, string $at = '2026-12-04 10:00:00'): UserList
    {
        $instant = new DateTimeImmutable($at.' UTC');

        return new UserList($id, $owner, new ListDefinition('Players'), $instant, $instant);
    }

    /**
     * @param list<string> $members
     *
     * @return list<string>
     */
    private function sorted(array $members): array
    {
        sort($members, \SORT_STRING);

        return $members;
    }
}
