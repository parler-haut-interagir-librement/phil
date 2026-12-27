<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use Phil\CuratedLists\Access;
use Phil\CuratedLists\AnyMemberPolicy;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\CuratorsOnlyPolicy;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Event\CollaboratorAdded;
use Phil\CuratedLists\Event\CollaboratorInvited;
use Phil\CuratedLists\Event\CollaboratorRemoved;
use Phil\CuratedLists\Event\EntryAdded;
use Phil\CuratedLists\Event\EntryRemoved;
use Phil\CuratedLists\Event\EntryUpdated;
use Phil\CuratedLists\Event\InvitationRemoved;
use Phil\CuratedLists\Event\ListCreated;
use Phil\CuratedLists\Event\ListDeleted;
use Phil\CuratedLists\Event\ListUpdated;
use Phil\CuratedLists\Exception\ContributionRefused;
use Phil\CuratedLists\Exception\EntryNotFound;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedLists\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\CuratedLists\Tests\Unit\Fixture\RefusingPolicy;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;
use Symfony\Component\Uid\Ulid;

#[CoversClass(CuratedLists::class)]
#[CoversClass(AnyMemberPolicy::class)]
#[CoversClass(CuratorsOnlyPolicy::class)]
#[CoversClass(ListNotFound::class)]
#[CoversClass(EntryNotFound::class)]
#[CoversClass(ListLimitReached::class)]
#[CoversClass(ContributionRefused::class)]
#[CoversClass(InvalidCuratedList::class)]
final class CuratedListsTest extends TestCase
{
    private MockClock $clock;

    private InMemoryCuratedListsStore $store;

    private RecordingDispatcher $events;

    private RefusingPolicy $policy;

    private CuratedLists $lists;

    protected function setUp(): void
    {
        $this->clock = new MockClock('2026-12-04 10:00:00', 'UTC');
        $this->store = new InMemoryCuratedListsStore();
        $this->events = new RecordingDispatcher();
        $this->policy = new RefusingPolicy(['troll']);
        $this->lists = new CuratedLists($this->store, $this->clock, $this->events, $this->policy);
    }

    private function make(Access $access = Access::Private, bool $ranked = false, string $owner = 'ada'): CuratedList
    {
        $list = $this->lists->create($owner, new ListDefinition('Picks', access: $access, ranked: $ranked));
        $this->events->events = [];

        return $list;
    }

    private function game(string $id): ItemRef
    {
        return new ItemRef('game', $id);
    }

    /**
     * @param list<Entry> $entries
     *
     * @return list<string>
     */
    private function items(array $entries): array
    {
        return array_map(static fn (Entry $entry): string => $entry->item->id, $entries);
    }

    public function testAMemberMakesAList(): void
    {
        $list = $this->lists->create('ada', new ListDefinition('Picks'));

        self::assertTrue(Ulid::isValid($list->id, Ulid::FORMAT_BASE_32));
        self::assertSame($list->id, strtoupper($list->id));
        self::assertSame('ada', $list->owner);
        self::assertSame('Picks', $list->definition->title);
        self::assertSame([], $list->collaborators);
        self::assertEquals($this->clock->now(), $list->createdAt);
        self::assertEquals($this->clock->now(), $list->updatedAt);
        self::assertSame($list, $this->store->find($list->id));
        self::assertEquals([new ListCreated('ada', $list->id)], $this->events->events);
    }

    public function testTheOwnerIsCheckedBeforeAnythingIsMade(): void
    {
        try {
            $this->lists->create('ada@example.com', new ListDefinition('Picks'));
            self::fail('An email address is not a member.');
        } catch (InvalidCuratedList) {
        }

        self::assertSame([], $this->store->listsOf('ada@example.com'));
        self::assertSame([], $this->events->events);
    }

    public function testAMemberOwnsTwoHundredListsAtMost(): void
    {
        for ($i = 0; $i < CuratedLists::MAX_LISTS; ++$i) {
            $this->lists->create('ada', new ListDefinition('List '.$i));
        }

        $this->lists->create('bob', new ListDefinition('Mine'));
        $this->events->events = [];

        try {
            $this->lists->create('ada', new ListDefinition('One more'));
            self::fail('The two hundred and first list is refused.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame('The member "ada" owns 200 lists, the most one member owns: delete one first.', $listLimitReached->getMessage());
        }

        self::assertCount(200, $this->store->listsOf('ada'));
        self::assertSame([], $this->events->events);
    }

    public function testTheOwnerChangesAList(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);
        $this->lists->add('ada', $list->id, $this->game('1'));

        $this->events->events = [];
        $this->clock->modify('+1 hour');

        $updated = $this->lists->update('ada', $list->id, new ListDefinition('Best', access: Access::Open, ranked: true));

        self::assertSame('Best', $updated->definition->title);
        self::assertSame(['bob'], $updated->collaborators);
        self::assertEquals($list->createdAt, $updated->createdAt);
        self::assertEquals($this->clock->now(), $updated->updatedAt);
        self::assertEquals($updated, $this->store->find($list->id));
        self::assertSame(1, $this->store->countEntries($list->id));
        self::assertEquals([new ListUpdated('ada', $list->id)], $this->events->events);
    }

    public function testACollaboratorDoesNotChangeTheList(): void
    {
        $list = $this->make(Access::Closed);
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);

        $this->expectException(ListNotFound::class);
        $this->expectExceptionMessageIs(\sprintf('There is no list "%s" here.', $list->id));

        $this->lists->update('bob', $list->id, new ListDefinition('Mine'));
    }

    public function testTheOwnerDeletesAListAndItsEntries(): void
    {
        $list = $this->make();
        $this->lists->add('ada', $list->id, $this->game('1'));
        $this->events->events = [];

        self::assertFalse($this->lists->delete('bob', $list->id));
        self::assertSame([], $this->events->events);
        self::assertTrue($this->lists->delete('ada', $list->id));
        self::assertNull($this->store->find($list->id));
        self::assertSame([], $this->store->entriesOf($list->id));
        self::assertEquals([new ListDeleted('ada', $list->id)], $this->events->events);
        self::assertFalse($this->lists->delete('ada', $list->id));
    }

    public function testAPrivateListIsSeenByItsCuratorsAndReadsAsNoListToOthers(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);

        self::assertSame($list->id, $this->lists->get('ada', $list->id)->id);
        self::assertSame($list->id, $this->lists->get('bob', $list->id)->id);

        foreach (['cy', null] as $viewer) {
            try {
                $this->lists->get($viewer, $list->id);
                self::fail('A private list is hidden.');
            } catch (ListNotFound $hidden) {
                self::assertSame(\sprintf('There is no list "%s" here.', $list->id), $hidden->getMessage());
            }
        }
    }

    public function testAPublicListIsSeenByAnyone(): void
    {
        $closed = $this->make(Access::Closed);
        $open = $this->make(Access::Open);

        self::assertSame($closed, $this->lists->get(null, $closed->id));
        self::assertSame($open, $this->lists->get('cy', $open->id));
    }

    public function testAnUnknownListIsNotFoundAndAWrongViewerRefused(): void
    {
        try {
            $this->lists->get('ada', new Ulid()->toBase32());
            self::fail('No such list.');
        } catch (ListNotFound) {
        }

        $list = $this->make(Access::Closed);
        $this->expectException(InvalidCuratedList::class);

        $this->lists->get('ada@example.com', $list->id);
    }

    public function testTheListsOfAMemberAreReadForTheirPageTheirProfileAndTheirCollaborations(): void
    {
        $private = $this->make();
        $closed = $this->make(Access::Closed);
        $open = $this->make(Access::Open);
        $theirs = $this->make(Access::Private, owner: 'bob');
        $this->lists->inviteCollaborator('bob', $theirs->id, 'ada');
        $this->lists->acceptInvitation('ada', $theirs->id);

        self::assertSame([$private->id, $closed->id, $open->id], array_map(static fn (CuratedList $list): string => $list->id, $this->lists->listsOf('ada')));
        self::assertSame([$closed->id, $open->id], array_map(static fn (CuratedList $list): string => $list->id, $this->lists->publicListsOf('ada')));
        self::assertSame([$theirs->id], array_map(static fn (CuratedList $list): string => $list->id, $this->lists->listsCuratedBy('ada')));
        self::assertSame([], $this->lists->listsCuratedBy('bob'));
    }

    public function testTheListsHoldingAnItemAreThoseTheViewerMaySee(): void
    {
        $private = $this->make();
        $closed = $this->make(Access::Closed);
        $this->make(Access::Open);
        $this->lists->add('ada', $private->id, $this->game('1'));
        $this->lists->add('ada', $closed->id, $this->game('1'));

        self::assertSame([$private->id, $closed->id], array_map(static fn (CuratedList $list): string => $list->id, $this->lists->listsContaining('ada', $this->game('1'))));
        self::assertSame([$closed->id], array_map(static fn (CuratedList $list): string => $list->id, $this->lists->listsContaining(null, $this->game('1'))));
        self::assertSame([$closed->id], array_map(static fn (CuratedList $list): string => $list->id, $this->lists->listsContaining('cy', $this->game('1'))));
        self::assertSame([], $this->lists->listsContaining('ada', $this->game('2')));
    }

    public function testAMemberInvitedCuratesTheListOnceTheyAccept(): void
    {
        $list = $this->make();
        $this->lists->add('ada', $list->id, $this->game('1'));
        $this->events->events = [];
        $this->clock->modify('+1 hour');

        self::assertTrue($this->lists->inviteCollaborator('ada', $list->id, 'bob'));
        self::assertTrue($this->lists->inviteCollaborator('ada', $list->id, 'cy'));
        self::assertFalse($this->lists->inviteCollaborator('ada', $list->id, 'bob'));

        $invited = $this->store->find($list->id);
        self::assertSame([[], ['bob', 'cy']], [$invited?->collaborators, $invited?->invited]);
        self::assertEquals($list->updatedAt, $invited?->updatedAt);
        self::assertEquals([$invited], $this->lists->invitationsOf('bob'));
        self::assertSame([], $this->lists->listsCuratedBy('bob'));

        foreach ([$this->lists->get(...), $this->lists->entries(...)] as $read) {
            try {
                $read('bob', $list->id);
                self::fail('An invited member does not see a private list.');
            } catch (ListNotFound) {
            }
        }

        $accepted = $this->lists->acceptInvitation('bob', $list->id);

        self::assertEquals($accepted, $this->store->find($list->id));
        self::assertSame([['bob'], ['cy']], [$accepted->collaborators, $accepted->invited]);
        self::assertEquals($this->clock->now(), $accepted->updatedAt);
        self::assertEquals([$accepted], $this->lists->listsCuratedBy('bob'));
        self::assertSame([], $this->lists->invitationsOf('bob'));
        self::assertFalse($this->lists->inviteCollaborator('ada', $list->id, 'bob'));
        self::assertEquals([new CollaboratorInvited('ada', $list->id, 'bob'), new CollaboratorInvited('ada', $list->id, 'cy'), new CollaboratorAdded('ada', $list->id, 'bob')], $this->events->events);
    }

    public function testAcceptingAgainChangesNothing(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);

        $this->events->events = [];
        $this->clock->modify('+1 hour');

        self::assertEquals($this->store->find($list->id), $this->lists->acceptInvitation('bob', $list->id));
        self::assertEquals($list->updatedAt, $this->store->find($list->id)?->updatedAt);
        self::assertSame([], $this->events->events);
    }

    public function testNobodyAcceptsAnInvitationThatIsNotTheirs(): void
    {
        $list = $this->make(Access::Open);
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');

        foreach ([['cy', $list->id], ['bob', new Ulid()->toBase32()]] as [$member, $id]) {
            try {
                $this->lists->acceptInvitation($member, $id);
                self::fail('There is no such invitation.');
            } catch (ListNotFound) {
            }
        }

        $this->lists->removeCollaborator('ada', $list->id, 'bob');
        $this->expectException(ListNotFound::class);

        $this->lists->acceptInvitation('bob', $list->id);
    }

    public function testAMemberDeclines(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->inviteCollaborator('ada', $list->id, 'cy');

        $this->events->events = [];
        $this->clock->modify('+1 hour');

        self::assertTrue($this->lists->declineInvitation('bob', $list->id));
        self::assertFalse($this->lists->declineInvitation('bob', $list->id));
        self::assertFalse($this->lists->declineInvitation('bob', new Ulid()->toBase32()));
        self::assertEquals($list->withInvited(['cy']), $this->store->find($list->id));
        self::assertEquals([new InvitationRemoved('ada', $list->id, 'bob', 'bob')], $this->events->events);
        self::assertTrue($this->lists->inviteCollaborator('ada', $list->id, 'bob'));
    }

    public function testACollaboratorDoesNotDeclineAnyMore(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);

        self::assertFalse($this->lists->declineInvitation('bob', $list->id));
        self::assertSame(['bob'], $this->store->find($list->id)?->collaborators);
    }

    public function testTheOwnerWithdrawsAnInvitation(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->events->events = [];

        self::assertTrue($this->lists->removeCollaborator('ada', $list->id, 'bob'));
        self::assertFalse($this->lists->removeCollaborator('ada', $list->id, 'bob'));
        self::assertSame([], $this->lists->invitationsOf('bob'));
        self::assertEquals([new InvitationRemoved('ada', $list->id, 'bob', 'ada')], $this->events->events);
    }

    public function testAnInvitedMemberHasNoPlaceToLeave(): void
    {
        $list = $this->make(Access::Open);
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');

        $this->expectException(ListNotFound::class);

        $this->lists->removeCollaborator('bob', $list->id, 'bob');
    }

    #[DataProvider('invitationCalls')]
    public function testTheInvitedMemberIsChecked(string $method): void
    {
        $this->expectException(InvalidCuratedList::class);

        match ($method) {
            'invitationsOf' => $this->lists->invitationsOf('bob@example.com'),
            'accept' => $this->lists->acceptInvitation('bob@example.com', new Ulid()->toBase32()),
            'accept, the list' => $this->lists->acceptInvitation('bob', 'no list'),
            'decline' => $this->lists->declineInvitation('bob@example.com', new Ulid()->toBase32()),
            default => $this->lists->declineInvitation('bob', 'no list'),
        };
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invitationCalls(): iterable
    {
        foreach (['invitationsOf', 'accept', 'accept, the list', 'decline', 'decline, the list'] as $call) {
            yield $call => [$call];
        }
    }

    public function testTheOwnerIsNotACollaborator(): void
    {
        $list = $this->make();

        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs('The owner of a list is not one of its collaborators.');

        $this->lists->inviteCollaborator('ada', $list->id, 'ada');
        $this->lists->acceptInvitation('ada', $list->id);
    }

    public function testOnlyTheOwnerInvites(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);

        $this->expectException(ListNotFound::class);

        $this->lists->inviteCollaborator('bob', $list->id, 'cy');
        $this->lists->acceptInvitation('cy', $list->id);
    }

    public function testAListHasTwentyCollaboratorsAtMost(): void
    {
        $list = $this->make();

        for ($i = 0; $i < CuratedLists::MAX_COLLABORATORS; ++$i) {
            $this->lists->inviteCollaborator('ada', $list->id, 'member-'.$i);
            $this->lists->acceptInvitation('member-'.$i, $list->id);
        }

        self::assertFalse($this->lists->inviteCollaborator('ada', $list->id, 'member-0'));

        try {
            $this->lists->inviteCollaborator('ada', $list->id, 'one-more');
            $this->lists->acceptInvitation('one-more', $list->id);
            self::fail('The twenty-first collaborator is refused.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame(\sprintf('The list "%s" has 20 collaborators and invited members, the most one list has.', $list->id), $listLimitReached->getMessage());
        }

        self::assertCount(20, $this->store->find($list->id)->collaborators ?? []);
    }

    public function testTheOwnerTakesACollaboratorOffAndACollaboratorLeaves(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);
        $this->lists->inviteCollaborator('ada', $list->id, 'cy');
        $this->lists->acceptInvitation('cy', $list->id);
        $this->lists->inviteCollaborator('ada', $list->id, 'dee');
        $this->lists->acceptInvitation('dee', $list->id);

        $entry = $this->lists->add('bob', $list->id, $this->game('1'));
        $this->events->events = [];
        $this->clock->modify('+1 hour');

        self::assertTrue($this->lists->removeCollaborator('ada', $list->id, 'bob'));
        self::assertTrue($this->lists->removeCollaborator('cy', $list->id, 'cy'));
        self::assertFalse($this->lists->removeCollaborator('ada', $list->id, 'bob'));

        $saved = $this->store->find($list->id);
        self::assertSame(['dee'], $saved?->collaborators);
        self::assertEquals($this->clock->now(), $saved->updatedAt);
        self::assertSame([$entry], $this->store->entriesOf($list->id));
        self::assertEquals([new CollaboratorRemoved('ada', $list->id, 'bob'), new CollaboratorRemoved('ada', $list->id, 'cy')], $this->events->events);
    }

    public function testACollaboratorTakesNobodyElseOff(): void
    {
        $list = $this->make(Access::Open);
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);
        $this->lists->inviteCollaborator('ada', $list->id, 'cy');
        $this->lists->acceptInvitation('cy', $list->id);

        $this->expectException(ListNotFound::class);

        $this->lists->removeCollaborator('cy', $list->id, 'bob');
    }

    public function testAStrangerTakesNobodyOffNotEvenThemselves(): void
    {
        $list = $this->make(Access::Open);

        try {
            $this->lists->removeCollaborator('cy', $list->id, 'cy');
            self::fail('A stranger does not leave a list they are not on.');
        } catch (ListNotFound) {
        }

        $this->expectException(ListNotFound::class);

        $this->lists->removeCollaborator('ada', new Ulid()->toBase32(), 'bob');
    }

    public function testACuratorPutsItemsOnTheirListInOrderWithANote(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);

        $this->events->events = [];

        $first = $this->lists->add('ada', $list->id, $this->game('1'), " Long.\r\nWorth it. ");
        $this->clock->modify('+1 hour');
        $second = $this->lists->add('bob', $list->id, $this->game('2'));

        self::assertTrue(Ulid::isValid($first->id, Ulid::FORMAT_BASE_32));
        self::assertSame($first->id, strtoupper($first->id));
        self::assertSame($list->id, $first->list);
        self::assertTrue($first->item->equals($this->game('1')));
        self::assertSame("Long.\nWorth it.", $first->note);
        self::assertSame('ada', $first->addedBy);
        self::assertSame('bob', $second->addedBy);
        self::assertSame('', $second->note);
        self::assertEquals($this->clock->now(), $second->addedAt);
        self::assertEquals($this->clock->now(), $second->updatedAt);
        self::assertSame([$first, $second], $this->lists->entries('ada', $list->id));
        self::assertSame([], $this->policy->asked);
        self::assertEquals([new EntryAdded($list->id, $first->id, 'ada'), new EntryAdded($list->id, $second->id, 'bob')], $this->events->events);
    }

    public function testAnItemIsOnAListOnce(): void
    {
        $list = $this->make();
        $this->lists->add('ada', $list->id, $this->game('1'));
        $this->lists->add('ada', $list->id, new ItemRef('book', '1'));

        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs('The item is on this list already.');

        $this->lists->add('ada', $list->id, $this->game('1'));
    }

    public function testTheNoteIsCheckedBeforeAnythingIsWritten(): void
    {
        $list = $this->make();

        try {
            $this->lists->add('ada', $list->id, $this->game('1'), str_repeat('a', 1001));
            self::fail('The note is too long.');
        } catch (InvalidCuratedList) {
        }

        self::assertSame([], $this->store->entriesOf($list->id));
        self::assertSame([], $this->events->events);
    }

    public function testAStrangerAddsToAnOpenListOnlyAndAsThePolicySays(): void
    {
        $open = $this->make(Access::Open);
        $closed = $this->make(Access::Closed);
        $private = $this->make();
        $entry = $this->lists->add('cy', $open->id, $this->game('1'));

        self::assertSame('cy', $entry->addedBy);
        self::assertSame([['cy', $open->id]], $this->policy->asked);

        try {
            $this->lists->add('troll', $open->id, $this->game('2'));
            self::fail('The policy refuses the troll.');
        } catch (ContributionRefused $contributionRefused) {
            self::assertSame(\sprintf('This cannot be done to the list "%s".', $open->id), $contributionRefused->getMessage());
        }

        try {
            $this->lists->add('cy', $closed->id, $this->game('1'));
            self::fail('A stranger does not add to a closed list.');
        } catch (ContributionRefused) {
        }

        try {
            $this->lists->add('cy', $private->id, $this->game('1'));
            self::fail('A stranger does not see a private list.');
        } catch (ListNotFound) {
        }

        self::assertSame([['cy', $open->id], ['troll', $open->id]], $this->policy->asked);
        self::assertSame([$entry], $this->store->entriesOf($open->id));
        self::assertSame([], $this->store->entriesOf($closed->id));
        self::assertEquals([new EntryAdded($open->id, $entry->id, 'cy')], $this->events->events);
    }

    public function testAListHoldsAThousandEntriesAtMost(): void
    {
        $list = $this->make();

        for ($i = 0; $i < CuratedLists::MAX_ENTRIES; ++$i) {
            $this->lists->add('ada', $list->id, $this->game((string) $i));
        }

        try {
            $this->lists->add('ada', $list->id, $this->game('one-more'));
            self::fail('The thousand and first entry is refused.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame(\sprintf('The list "%s" holds 1000 entries, the most one list holds.', $list->id), $listLimitReached->getMessage());
        }

        self::assertSame(1000, $this->store->countEntries($list->id));
    }

    public function testACuratorChangesAnyNoteAndAContributorTheirOwn(): void
    {
        $list = $this->make(Access::Open);
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);

        $mine = $this->lists->add('cy', $list->id, $this->game('1'), 'Mine.');
        $theirs = $this->lists->add('dee', $list->id, $this->game('2'));
        $this->events->events = [];
        $this->clock->modify('+1 hour');

        $byContributor = $this->lists->annotate('cy', $list->id, $mine->id, ' Better. ');
        self::assertSame('Better.', $byContributor->note);
        self::assertEquals($this->clock->now(), $byContributor->updatedAt);
        self::assertEquals($mine->addedAt, $byContributor->addedAt);

        $byCurator = $this->lists->annotate('bob', $list->id, $theirs->id, 'Fixed.');
        self::assertSame('Fixed.', $byCurator->note);
        self::assertSame([$byContributor, $byCurator], $this->store->entriesOf($list->id));

        try {
            $this->lists->annotate('cy', $list->id, $theirs->id, 'Not mine.');
            self::fail('A contributor changes their own notes only.');
        } catch (ContributionRefused) {
        }

        self::assertEquals([new EntryUpdated($list->id, $mine->id, 'cy'), new EntryUpdated($list->id, $theirs->id, 'bob')], $this->events->events);
    }

    public function testAnUnknownEntryIsNotFound(): void
    {
        $list = $this->make();
        $unknown = new Ulid()->toBase32();

        try {
            $this->lists->annotate('ada', $list->id, $unknown, 'Note.');
            self::fail('No such entry.');
        } catch (EntryNotFound $entryNotFound) {
            self::assertSame(\sprintf('There is no entry "%s" on this list.', $unknown), $entryNotFound->getMessage());
        }

        try {
            $this->lists->remove('ada', $list->id, $unknown);
            self::fail('No such entry.');
        } catch (EntryNotFound) {
        }

        $this->expectException(InvalidCuratedList::class);

        $this->lists->annotate('ada', $list->id, 'not-an-entry', 'Note.');
    }

    public function testAnEntryOfAnotherListIsNotFound(): void
    {
        $list = $this->make();
        $other = $this->make();
        $entry = $this->lists->add('ada', $other->id, $this->game('1'));

        $this->expectException(EntryNotFound::class);

        $this->lists->remove('ada', $list->id, $entry->id);
    }

    public function testACuratorRemovesAnyEntryAndAContributorTheirOwn(): void
    {
        $list = $this->make(Access::Open);
        $mine = $this->lists->add('cy', $list->id, $this->game('1'));
        $theirs = $this->lists->add('dee', $list->id, $this->game('2'));
        $kept = $this->lists->add('dee', $list->id, $this->game('3'));
        $this->events->events = [];

        try {
            $this->lists->remove('cy', $list->id, $theirs->id);
            self::fail('A contributor removes their own entries only.');
        } catch (ContributionRefused) {
        }

        $this->lists->remove('cy', $list->id, $mine->id);
        $this->lists->remove('ada', $list->id, $theirs->id);

        self::assertSame([$kept], $this->store->entriesOf($list->id));
        self::assertEquals([new EntryRemoved($list->id, $mine->id, 'cy'), new EntryRemoved($list->id, $theirs->id, 'ada')], $this->events->events);
    }

    public function testACuratorMovesAnEntry(): void
    {
        $list = $this->make(ranked: true);
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);

        $entries = [];

        foreach (['1', '2', '3', '4'] as $id) {
            $entries[$id] = $this->lists->add('ada', $list->id, $this->game($id));
        }

        $this->events->events = [];

        $this->lists->move('ada', $list->id, $entries['3']->id, 1);
        self::assertSame(['3', '1', '2', '4'], $this->items($this->lists->entries('ada', $list->id)));

        $this->lists->move('bob', $list->id, $entries['3']->id, 4);
        self::assertSame(['1', '2', '4', '3'], $this->items($this->lists->entries('ada', $list->id)));

        $this->lists->move('ada', $list->id, $entries['1']->id, 2);
        self::assertSame(['2', '1', '4', '3'], $this->items($this->lists->entries('ada', $list->id)));

        $this->lists->move('ada', $list->id, $entries['4']->id, 3);
        self::assertSame(['2', '1', '4', '3'], $this->items($this->lists->entries('ada', $list->id)));

        self::assertEquals([
            new EntryUpdated($list->id, $entries['3']->id, 'ada'),
            new EntryUpdated($list->id, $entries['3']->id, 'bob'),
            new EntryUpdated($list->id, $entries['1']->id, 'ada'),
            new EntryUpdated($list->id, $entries['4']->id, 'ada'),
        ], $this->events->events);
    }

    public function testAPlaceOutsideTheListIsRefused(): void
    {
        $list = $this->make();
        $entry = $this->lists->add('ada', $list->id, $this->game('1'));
        $this->lists->add('ada', $list->id, $this->game('2'));

        foreach ([0, 3] as $place) {
            try {
                $this->lists->move('ada', $list->id, $entry->id, $place);
                self::fail('The place is outside the list.');
            } catch (InvalidCuratedList $refused) {
                self::assertSame('The place of an entry is between 1 and 2.', $refused->getMessage());
            }
        }

        $this->expectException(EntryNotFound::class);

        $this->lists->move('ada', $list->id, new Ulid()->toBase32(), 1);
    }

    public function testAContributorDoesNotMoveEntries(): void
    {
        $list = $this->make(Access::Open);
        $entry = $this->lists->add('cy', $list->id, $this->game('1'));

        $this->expectException(ContributionRefused::class);

        $this->lists->move('cy', $list->id, $entry->id, 1);
    }

    public function testTheEntryOfAnItemIsFoundOnAListTheViewerSees(): void
    {
        $list = $this->make(Access::Closed);
        $entry = $this->lists->add('ada', $list->id, $this->game('1'));

        self::assertSame($entry, $this->lists->entryOf(null, $list->id, $this->game('1')));
        self::assertNull($this->lists->entryOf('cy', $list->id, $this->game('2')));
        self::assertSame([$entry], $this->lists->entries(null, $list->id));

        $private = $this->make();
        $this->expectException(ListNotFound::class);

        $this->lists->entryOf('cy', $private->id, $this->game('1'));
    }

    public function testTheEntriesOfAPrivateListAreHidden(): void
    {
        $list = $this->make();

        $this->expectException(ListNotFound::class);

        $this->lists->entries('cy', $list->id);
    }

    public function testTheExportOfAMemberGivesTheirListsAndTheirContributions(): void
    {
        $list = $this->make(Access::Open);
        $mine = $this->lists->add('ada', $list->id, $this->game('1'), 'Mine.');
        $theirs = $this->make(Access::Open, owner: 'bob');
        $contribution = $this->lists->add('ada', $theirs->id, $this->game('2'), 'For bob.');
        $this->lists->add('bob', $theirs->id, $this->game('3'));

        $export = $this->lists->exportOf('ada');

        self::assertSame([$list->toArray() + ['entries' => [$mine->toArray()]]], $export['lists']);
        self::assertSame([['list' => $theirs->id] + $contribution->toArray()], $export['contributions']);
        self::assertSame(['lists' => [], 'contributions' => []], $this->lists->exportOf('cy'));
    }

    public function testTheExportOfAFormerCollaboratorLeavesOutTheNotesAnotherMemberWrote(): void
    {
        $list = $this->make();
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);

        $mine = $this->lists->add('bob', $list->id, $this->game('1'), 'By bob.');
        $rewritten = $this->lists->add('bob', $list->id, $this->game('2'), 'By bob too.');
        $bare = $this->lists->add('bob', $list->id, $this->game('3'));
        $this->lists->removeCollaborator('ada', $list->id, 'bob');
        $this->clock->modify('+1 day');
        $rewritten = $this->lists->annotate('ada', $list->id, $rewritten->id, 'Bob left the club.');

        $expected = $rewritten->toArray();
        unset($expected['note']);

        self::assertSame([
            ['list' => $list->id] + $mine->toArray(),
            ['list' => $list->id] + $expected,
            ['list' => $list->id] + $bare->toArray(),
        ], $this->lists->exportOf('bob')['contributions']);
        self::assertSame([$mine->toArray(), $rewritten->toArray(), $bare->toArray()], $this->lists->exportOf('ada')['lists'][0]['entries'] ?? null);
    }

    public function testForgettingAMemberErasesTheirListsPlacesAndEntriesWithoutAnEvent(): void
    {
        $own = $this->make(owner: 'bob');
        $list = $this->make(Access::Open);
        $this->lists->inviteCollaborator('ada', $list->id, 'bob');
        $this->lists->acceptInvitation('bob', $list->id);
        $this->lists->add('bob', $list->id, $this->game('1'));

        $kept = $this->lists->add('ada', $list->id, $this->game('2'));
        $this->events->events = [];

        $this->lists->forgetMember('bob');

        self::assertNull($this->store->find($own->id));
        self::assertSame([], $this->store->find($list->id)?->collaborators);
        self::assertSame([$kept], $this->store->entriesOf($list->id));
        self::assertSame([], $this->events->events);

        $this->expectException(InvalidCuratedList::class);

        $this->lists->forgetMember('bob@example.com');
    }

    public function testForgettingAnItemTakesItOffEveryListWithoutAnEvent(): void
    {
        $list = $this->make();
        $this->lists->add('ada', $list->id, $this->game('1'));
        $kept = $this->lists->add('ada', $list->id, $this->game('2'));
        $this->events->events = [];

        $this->lists->forgetItem($this->game('1'));

        self::assertSame([$kept], $this->store->entriesOf($list->id));
        self::assertSame([], $this->events->events);
    }

    public function testTheServiceRunsWithoutADispatcherAndRefusesStrangersWithoutAPolicy(): void
    {
        $lists = new CuratedLists($this->store, $this->clock);
        $list = $lists->create('ada', new ListDefinition('Picks', access: Access::Open));
        $lists->update('ada', $list->id, new ListDefinition('Picks', access: Access::Open, ranked: true));
        $lists->inviteCollaborator('ada', $list->id, 'bob');
        $lists->acceptInvitation('bob', $list->id);
        $lists->inviteCollaborator('ada', $list->id, 'dee');
        self::assertTrue($lists->declineInvitation('dee', $list->id));
        $lists->inviteCollaborator('ada', $list->id, 'dee');
        self::assertTrue($lists->removeCollaborator('ada', $list->id, 'dee'));

        try {
            $lists->add('cy', $list->id, $this->game('1'));
            self::fail('Without a policy, nobody but the curators adds to an open list.');
        } catch (ContributionRefused) {
        }

        $entry = $lists->add('bob', $list->id, $this->game('1'));
        $other = $lists->add('ada', $list->id, $this->game('2'));
        $lists->removeCollaborator('bob', $list->id, 'bob');
        $lists->annotate('bob', $list->id, $entry->id, 'Note.');
        $lists->move('ada', $list->id, $other->id, 1);
        $lists->remove('bob', $list->id, $entry->id);

        self::assertSame([$other], $lists->entries('ada', $list->id));
        self::assertTrue($lists->delete('ada', $list->id));
    }

    public function testAnyMemberContributesUnderTheOpenPolicyAndNobodyUnderTheDefault(): void
    {
        $list = $this->make(Access::Open);
        $found = $this->store->find($list->id);
        self::assertNotNull($found);

        self::assertTrue(new AnyMemberPolicy()->mayContribute('cy', $found));
        self::assertFalse(new CuratorsOnlyPolicy()->mayContribute('cy', $found));
        self::assertSame('cy', new CuratedLists($this->store, $this->clock, policy: new AnyMemberPolicy())->add('cy', $list->id, $this->game('1'))->addedBy);
    }
}
