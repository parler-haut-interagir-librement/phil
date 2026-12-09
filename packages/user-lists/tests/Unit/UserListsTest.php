<?php

declare(strict_types=1);

namespace Phil\UserLists\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\UserLists\AnyMemberPolicy;
use Phil\UserLists\Event\ListCreated;
use Phil\UserLists\Event\ListDeleted;
use Phil\UserLists\Event\ListUpdated;
use Phil\UserLists\Event\MemberAdded;
use Phil\UserLists\Event\MemberRemoved;
use Phil\UserLists\Exception\InvalidUserList;
use Phil\UserLists\Exception\ListLimitReached;
use Phil\UserLists\Exception\ListNotFound;
use Phil\UserLists\Exception\MemberRefused;
use Phil\UserLists\InMemoryUserListsStore;
use Phil\UserLists\ListDefinition;
use Phil\UserLists\RepliesPolicy;
use Phil\UserLists\Tests\Unit\Fixture\CheckingStore;
use Phil\UserLists\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\UserLists\Tests\Unit\Fixture\RefusingPolicy;
use Phil\UserLists\UserList;
use Phil\UserLists\UserLists;
use Phil\UserLists\Visibility;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

#[CoversClass(UserLists::class)]
#[CoversClass(AnyMemberPolicy::class)]
#[CoversClass(ListNotFound::class)]
#[CoversClass(ListLimitReached::class)]
#[CoversClass(MemberRefused::class)]
#[CoversClass(InvalidUserList::class)]
final class UserListsTest extends TestCase
{
    private MockClock $clock;

    private InMemoryUserListsStore $store;

    private RecordingDispatcher $events;

    private UserLists $lists;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-04 10:00:00', 'UTC');
        $this->store = new InMemoryUserListsStore();
        $this->events = new RecordingDispatcher();
        $this->lists = new UserLists($this->store, $this->clock, $this->events);
    }

    public function testAMemberMakesAList(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));

        self::assertTrue(Ulid::isValid($list->id, Ulid::FORMAT_BASE_32));
        self::assertSame($list->id, strtoupper($list->id));
        self::assertSame('ada', $list->owner);
        self::assertSame('Players', $list->definition->title);
        self::assertEquals($this->clock->now(), $list->createdAt);
        self::assertEquals($this->clock->now(), $list->updatedAt);
        self::assertSame($list, $this->store->find($list->id));
        self::assertEquals([new ListCreated('ada', $list->id)], $this->events->events);
    }

    public function testTheOwnerIsCheckedBeforeAnythingIsMade(): void
    {
        try {
            $this->lists->create('ada@example.com', new ListDefinition('Players'));
            self::fail('An email address is not a member.');
        } catch (InvalidUserList) {
        }

        self::assertSame([], $this->store->listsOf('ada@example.com'));
        self::assertSame([], $this->events->events);
    }

    public function testAMemberKeepsAHundredListsAtMost(): void
    {
        for ($i = 1; $i <= UserLists::MAX_LISTS; ++$i) {
            $this->lists->create('ada', new ListDefinition('List '.$i));
        }

        $this->lists->create('bob', new ListDefinition('His own'));

        $this->expectException(ListLimitReached::class);
        $this->expectExceptionMessageIs('The member "ada" keeps 100 lists, the most one member keeps: delete one first.');

        $this->lists->create('ada', new ListDefinition('One more'));
    }

    public function testTheOwnerChangesTheirListAndKeepsItsMembers(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));
        $this->lists->add('ada', $list->id, 'bob');
        $this->clock->modify('+1 hour');
        $this->events->events = [];

        $updated = $this->lists->update('ada', $list->id, new ListDefinition('Friday players', 'Our table', Visibility::Shared, true, RepliesPolicy::None));

        self::assertSame($list->id, $updated->id);
        self::assertSame('Friday players', $updated->definition->title);
        self::assertEquals($list->createdAt, $updated->createdAt);
        self::assertEquals(new DateTimeImmutable('2026-12-04 11:00:00', new DateTimeZone('UTC')), $updated->updatedAt);
        self::assertSame($updated, $this->store->find($list->id));
        self::assertSame(['bob'], $this->lists->members('ada', $list->id));
        self::assertEquals([new ListUpdated('ada', $list->id)], $this->events->events);
    }

    public function testOnlyTheOwnerChangesAList(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players', visibility: Visibility::Shared));

        $this->expectException(ListNotFound::class);
        $this->expectExceptionMessageIs(\sprintf('There is no list "%s" here.', $list->id));

        $this->lists->update('bob', $list->id, new ListDefinition('Mine now'));
    }

    public function testAnUnknownListIsNotFound(): void
    {
        $this->expectException(ListNotFound::class);

        $this->lists->update('ada', new Ulid()->toBase32(), new ListDefinition('Players'));
    }

    public function testAListIdentifierIsChecked(): void
    {
        $this->expectException(InvalidUserList::class);

        $this->lists->get('ada', 'not-a-list');
    }

    public function testTheOwnerDeletesTheirListAndItsMembers(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));
        $this->lists->add('ada', $list->id, 'bob');
        $this->events->events = [];

        self::assertFalse($this->lists->delete('bob', $list->id));
        self::assertSame([], $this->events->events);
        self::assertTrue($this->lists->delete('ada', $list->id));
        self::assertNull($this->store->find($list->id));
        self::assertSame([], $this->store->membersOf($list->id));
        self::assertEquals([new ListDeleted('ada', $list->id)], $this->events->events);
        self::assertFalse($this->lists->delete('ada', $list->id));
        self::assertEquals([new ListDeleted('ada', $list->id)], $this->events->events);
    }

    public function testAPrivateListIsSeenByItsOwnerAlone(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));
        $this->lists->add('ada', $list->id, 'bob');

        self::assertSame($list, $this->lists->get('ada', $list->id));
        self::assertSame(['bob'], $this->lists->members('ada', $list->id));

        foreach (['bob', null] as $viewer) {
            try {
                $this->lists->get($viewer, $list->id);
                self::fail('Someone else sees a private list.');
            } catch (ListNotFound $exception) {
                self::assertSame(\sprintf('There is no list "%s" here.', $list->id), $exception->getMessage());
            }

            try {
                $this->lists->members($viewer, $list->id);
                self::fail('Someone else sees the members of a private list.');
            } catch (ListNotFound) {
            }
        }
    }

    public function testASharedListIsSeenByAnyoneWithItsAddress(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players', visibility: Visibility::Shared));
        $this->lists->add('ada', $list->id, 'bob');

        self::assertSame($list, $this->lists->get('carol', $list->id));
        self::assertSame($list, $this->lists->get(null, $list->id));
        self::assertSame(['bob'], $this->lists->members(null, $list->id));
    }

    public function testTheViewerIsChecked(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players', visibility: Visibility::Shared));

        $this->expectException(InvalidUserList::class);

        $this->lists->get('', $list->id);
    }

    public function testTheListsOfAMemberComeInTheOrderTheyWereMade(): void
    {
        $first = $this->lists->create('ada', new ListDefinition('Zebras', visibility: Visibility::Shared));
        $second = $this->lists->create('ada', new ListDefinition('Antelopes'));
        $third = $this->lists->create('ada', new ListDefinition('Lions', visibility: Visibility::Shared));
        $this->lists->create('bob', new ListDefinition('His own', visibility: Visibility::Shared));

        self::assertSame([$first, $second, $third], $this->lists->listsOf('ada'));
        self::assertSame([$first, $third], $this->lists->sharedListsOf('ada'));
        self::assertSame([], $this->lists->sharedListsOf('carol'));
    }

    public function testTheMemberCountsAreReadInOneGo(): void
    {
        $players = $this->lists->create('ada', new ListDefinition('Players'));
        $empty = $this->lists->create('ada', new ListDefinition('Empty'));
        $this->lists->addMany('ada', $players->id, ['bob', 'carol']);

        self::assertSame([$players->id => 2, $empty->id => 0], $this->lists->memberCounts('ada'));
        self::assertSame([], $this->lists->memberCounts('bob'));
    }

    public function testAMemberIsPutOnAListOnce(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));
        $this->events->events = [];

        self::assertTrue($this->lists->add('ada', $list->id, 'bob'));
        self::assertFalse($this->lists->add('ada', $list->id, 'bob'));
        self::assertSame(['bob'], $this->lists->members('ada', $list->id));
        self::assertEquals([new MemberAdded('ada', $list->id, 'bob')], $this->events->events);
    }

    public function testManyMembersArePutOnAListAtOnceEachOnce(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));
        $this->lists->add('ada', $list->id, 'bob');
        $this->events->events = [];

        self::assertSame(2, $this->lists->addMany('ada', $list->id, ['carol', 'bob', 'dave', 'carol']));
        self::assertSame(['bob', 'carol', 'dave'], $this->lists->members('ada', $list->id));
        self::assertEquals([new MemberAdded('ada', $list->id, 'carol'), new MemberAdded('ada', $list->id, 'dave')], $this->events->events);
        self::assertSame(0, $this->lists->addMany('ada', $list->id, []));
        self::assertSame(0, $this->lists->addMany('ada', $list->id, ['bob', 'dave']));
        self::assertEquals([new MemberAdded('ada', $list->id, 'carol'), new MemberAdded('ada', $list->id, 'dave')], $this->events->events);
    }

    public function testOneCallAddsAHundredMembersAtMost(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));

        self::assertSame(100, $this->lists->addMany('ada', $list->id, array_map(static fn (int $i): string => 'member-'.$i, range(1, 100))));

        try {
            $this->lists->addMany('ada', $list->id, array_map(static fn (int $i): string => 'other-'.$i, range(1, 101)));
            self::fail('One call adds more than a hundred members.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame('One call adds 100 members at most.', $listLimitReached->getMessage());
        }

        self::assertCount(100, $this->lists->members('ada', $list->id));
    }

    public function testTheBatchIsBoundedBeforeTheListIsRead(): void
    {
        $this->expectException(ListLimitReached::class);

        $this->lists->addMany('ada', new Ulid()->toBase32(), array_fill(0, 101, 'bob'));
    }

    public function testAListHoldsFiveThousandMembersAtMostAllOrNone(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));
        $this->store->addMembers($list->id, array_map(static fn (int $i): string => 'member-'.$i, range(1, UserLists::MAX_MEMBERS - 2)), UserLists::MAX_MEMBERS);

        self::assertSame(2, $this->lists->addMany('ada', $list->id, ['bob', 'carol']));
        self::assertSame(0, $this->lists->addMany('ada', $list->id, ['bob']));
        $this->events->events = [];

        try {
            $this->lists->add('ada', $list->id, 'dave');
            self::fail('A list holds more than its most.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame(\sprintf('The list "%s" would hold more than 5000 members, the most one list holds.', $list->id), $listLimitReached->getMessage());
        }

        self::assertCount(UserLists::MAX_MEMBERS, $this->lists->members('ada', $list->id));
        self::assertSame([], $this->events->events);
    }

    public function testTheLimitCountsOnlyTheMembersNotOnTheListYet(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));
        $this->store->addMembers($list->id, array_map(static fn (int $i): string => 'member-'.$i, range(1, UserLists::MAX_MEMBERS - 1)), UserLists::MAX_MEMBERS);

        self::assertSame(1, $this->lists->addMany('ada', $list->id, ['member-1', 'member-2', 'bob']));
    }

    public function testAMemberDoesNotPutThemselvesOnTheirList(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));

        try {
            $this->lists->addMany('ada', $list->id, ['bob', 'ada']);
            self::fail('The owner is on their own list.');
        } catch (InvalidUserList $invalidUserList) {
            self::assertSame('A member does not put themselves on their own list.', $invalidUserList->getMessage());
        }

        self::assertSame([], $this->lists->members('ada', $list->id));
    }

    public function testEveryMemberIsCheckedBeforeAnyIsAdded(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));

        try {
            $this->lists->addMany('ada', $list->id, ['bob', 'carol@example.com']);
            self::fail('An email address is put on a list.');
        } catch (InvalidUserList) {
        }

        self::assertSame([], $this->lists->members('ada', $list->id));
    }

    public function testOnlyTheOwnerAddsToAList(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players', visibility: Visibility::Shared));

        $this->expectException(ListNotFound::class);

        $this->lists->add('bob', $list->id, 'carol');
    }

    public function testThePolicyIsAskedForEachNewMemberAndRefusesAll(): void
    {
        $policy = new RefusingPolicy(['dave']);
        $lists = new UserLists($this->store, $this->clock, $this->events, $policy);
        $list = $lists->create('ada', new ListDefinition('Players'));
        $lists->add('ada', $list->id, 'bob');
        $this->events->events = [];

        try {
            $lists->addMany('ada', $list->id, ['bob', 'carol', 'dave', 'erin']);
            self::fail('The policy refused a member, and the call went through.');
        } catch (MemberRefused $memberRefused) {
            self::assertSame('The member "dave" cannot be put on this list.', $memberRefused->getMessage());
        }

        self::assertSame([['ada', 'bob'], ['ada', 'carol'], ['ada', 'dave']], $policy->asked);
        self::assertSame(['bob'], $lists->members('ada', $list->id));
        self::assertSame([], $this->events->events);
        self::assertSame(1, $lists->addMany('ada', $list->id, ['bob', 'erin']));
    }

    public function testThePolicyIsNotAskedForAMemberAlreadyOnTheList(): void
    {
        $policy = new RefusingPolicy(['bob']);
        $lists = new UserLists($this->store, $this->clock, null, $policy);
        $list = $lists->create('ada', new ListDefinition('Players'));
        $this->store->addMembers($list->id, ['bob'], UserLists::MAX_MEMBERS);

        self::assertFalse($lists->add('ada', $list->id, 'bob'));
        self::assertSame([], $policy->asked);
    }

    public function testTheStoreReceivesListsAndNoWriteWhenNothingIsNew(): void
    {
        $store = new CheckingStore();
        $lists = new UserLists($store, $this->clock);
        $list = $lists->create('ada', new ListDefinition('Players', exclusive: true));

        self::assertSame(2, $lists->addMany('ada', $list->id, ['bob', 'bob', 'carol']));
        self::assertSame(1, $lists->addMany('ada', $list->id, ['bob', 'carol', 'dave', 'carol']));
        self::assertSame(0, $lists->addMany('ada', $list->id, ['carol', 'bob']));
        self::assertSame([[$list->id, ['bob', 'carol']], [$list->id, ['dave']]], $store->added);
        self::assertSame([$list->id => 3], $lists->memberCounts('ada'));
        self::assertSame(['bob', 'carol', 'dave'], $lists->exclusiveMembersOf('ada'));
    }

    public function testOnlyTheMembersTheStorePutOnAreCountedAndAnnounced(): void
    {
        // The store read the list before another request put bob on it.
        $store = new CheckingStore();
        $lists = new UserLists($store, $this->clock, $this->events);
        $list = $lists->create('ada', new ListDefinition('Players'));
        $lists->add('ada', $list->id, 'bob');
        $store->staleReads = true;
        $this->events->events = [];

        self::assertSame(1, $lists->addMany('ada', $list->id, ['bob', 'carol']));
        self::assertEquals([new MemberAdded('ada', $list->id, 'carol')], $this->events->events);
        self::assertSame(['bob', 'carol'], $lists->members('ada', $list->id));
    }

    public function testAnyMemberIsWelcomeByDefault(): void
    {
        self::assertTrue(new AnyMemberPolicy()->mayAdd('ada', 'bob'));
    }

    public function testTheOwnerTakesAMemberOffTheirList(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));
        $this->lists->addMany('ada', $list->id, ['bob', 'carol']);
        $this->events->events = [];

        self::assertTrue($this->lists->remove('ada', $list->id, 'bob'));
        self::assertFalse($this->lists->remove('ada', $list->id, 'bob'));
        self::assertSame(['carol'], $this->lists->members('ada', $list->id));
        self::assertEquals([new MemberRemoved('ada', $list->id, 'bob')], $this->events->events);
    }

    public function testOnlyTheOwnerTakesAMemberOff(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players', visibility: Visibility::Shared));
        $this->lists->add('ada', $list->id, 'carol');

        try {
            $this->lists->remove('bob', $list->id, 'carol');
            self::fail('Someone else changes a list.');
        } catch (ListNotFound) {
        }

        self::assertSame(['carol'], $this->lists->members('ada', $list->id));
    }

    public function testTheMemberTakenOffIsChecked(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players'));

        $this->expectException(InvalidUserList::class);

        $this->lists->remove('ada', $list->id, "bob\n");
    }

    public function testTheOwnerNamesTheRecipientsOfAnInvitationByTheirList(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players', visibility: Visibility::Shared));
        $this->lists->addMany('ada', $list->id, ['bob', 'carol']);

        self::assertSame(['bob', 'carol'], $this->lists->recipientsOf('ada', $list->id));

        $this->expectException(ListNotFound::class);

        $this->lists->recipientsOf('bob', $list->id);
    }

    public function testTheListsContainingAMemberAreTheOwnersOnly(): void
    {
        $players = $this->lists->create('ada', new ListDefinition('Players'));
        $friends = $this->lists->create('ada', new ListDefinition('Friends'));
        $neighbours = $this->lists->create('ada', new ListDefinition('Neighbours'));
        $his = $this->lists->create('carol', new ListDefinition('His own'));
        $this->lists->add('ada', $neighbours->id, 'bob');
        $this->lists->add('ada', $players->id, 'bob');
        $this->lists->add('ada', $friends->id, 'dave');
        $this->lists->add('carol', $his->id, 'bob');

        self::assertSame([$players, $neighbours], $this->lists->listsContaining('ada', 'bob'));
        self::assertSame([], $this->lists->listsContaining('ada', 'erin'));
    }

    public function testTheMembersOfExclusiveListsLeaveTheHomeFeed(): void
    {
        $exclusive = $this->lists->create('ada', new ListDefinition('Work', exclusive: true));
        $other = $this->lists->create('ada', new ListDefinition('Games', exclusive: true));
        $inclusive = $this->lists->create('ada', new ListDefinition('Friends'));
        $this->lists->addMany('ada', $exclusive->id, ['bob', 'carol']);
        $this->lists->addMany('ada', $other->id, ['carol', 'dave']);
        $this->lists->add('ada', $inclusive->id, 'erin');

        $members = $this->lists->exclusiveMembersOf('ada');
        sort($members);

        self::assertSame(['bob', 'carol', 'dave'], $members);
        self::assertSame([], $this->lists->exclusiveMembersOf('bob'));
    }

    public function testNoExclusiveListMeansNoRead(): void
    {
        $this->lists->create('ada', new ListDefinition('Friends'));

        self::assertSame([], $this->lists->exclusiveMembersOf('ada'));
    }

    public function testTheOwnersDataIsExportedWithTheMembers(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Players', 'Our table', Visibility::Shared, true, RepliesPolicy::Followed));
        $this->lists->addMany('ada', $list->id, ['bob', 'carol']);

        self::assertSame([[
            'id' => $list->id,
            'created_at' => '2026-12-04T10:00:00+00:00',
            'updated_at' => '2026-12-04T10:00:00+00:00',
            'title' => 'Players',
            'description' => 'Our table',
            'visibility' => 'shared',
            'exclusive' => true,
            'replies_policy' => 'followed',
            'members' => ['bob', 'carol'],
        ]], $this->lists->exportOf('ada'));
        self::assertSame([], $this->lists->exportOf('bob'));
    }

    public function testAMemberForgottenLeavesNoListAndNoPlaceOnAny(): void
    {
        $hers = $this->lists->create('ada', new ListDefinition('Players'));
        $his = $this->lists->create('bob', new ListDefinition('Friends'));
        $this->lists->addMany('ada', $hers->id, ['bob', 'carol']);
        $this->lists->addMany('bob', $his->id, ['ada', 'carol']);

        $this->events->events = [];

        $this->lists->forgetMember('ada');

        self::assertSame([], $this->lists->listsOf('ada'));
        self::assertNull($this->store->find($hers->id));
        self::assertSame(['carol'], $this->lists->members('bob', $his->id));
        self::assertSame([], $this->events->events);
    }

    public function testTheMemberForgottenIsChecked(): void
    {
        $this->expectException(InvalidUserList::class);

        $this->lists->forgetMember('');
    }

    public function testTheServiceWorksWithoutADispatcher(): void
    {
        $lists = new UserLists(new InMemoryUserListsStore(), $this->clock);
        $list = $lists->create('ada', new ListDefinition('Players'));

        self::assertTrue($lists->add('ada', $list->id, 'bob'));
        self::assertTrue($lists->remove('ada', $list->id, 'bob'));
        self::assertInstanceOf(UserList::class, $lists->update('ada', $list->id, new ListDefinition('Friends')));
        self::assertTrue($lists->delete('ada', $list->id));
    }
}
