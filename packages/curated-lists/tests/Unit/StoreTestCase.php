<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use DateTimeImmutable;
use Phil\CuratedLists\Access;
use Phil\CuratedLists\Contract\CuratedListsStoreInterface;
use Phil\CuratedLists\CuratedList;
use Phil\CuratedLists\Entry;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * What every store keeps of the contract, run against each of them.
 */
abstract class StoreTestCase extends TestCase
{
    private ?CuratedListsStoreInterface $store = null;

    abstract protected function newStore(): CuratedListsStoreInterface;

    public function testAListIsFoundUpdatedAndDeletedWithItsEntriesAndCollaborators(): void
    {
        $list = $this->list('L1', 'ada');
        $this->entry('E1', 'L1', '1');
        $this->store()->invite('L1', 'bob', 20, $this->at());
        $this->store()->acceptInvitation('L1', 'bob', $this->at());

        self::assertEquals($list->withCollaborators(['bob'], $this->at()), $this->store()->find('L1'));
        self::assertNull($this->store()->find('L2'));

        $renamed = $list->withDefinition(new ListDefinition('Renamed', "Line one\nline two", Access::Open, true), $this->at('11:00'));
        $this->store()->update($renamed);

        $this->store()->invite('L1', 'cy', 20, $this->at());

        self::assertEquals($renamed->withCollaborators(['bob'], $this->at('11:00'))->withInvited(['cy']), $this->store()->find('L1'));
        self::assertSame(1, $this->store()->countEntries('L1'));

        $this->store()->delete('L1');

        self::assertNull($this->store()->find('L1'));
        self::assertSame([], $this->store()->entriesOf('L1'));
        self::assertSame(0, $this->store()->countEntries('L1'));
        self::assertSame([], $this->store()->listsWithCollaborator('bob'));
        self::assertSame([], $this->store()->listsWithInvitation('cy'));
    }

    /**
     * @param list<string> $collaborators
     * @param list<string> $invited
     */
    #[TestWith([['bob'], ['cy']])]
    #[TestWith([['bob'], []])]
    #[TestWith([[], ['cy']])]
    public function testANewListComesWithoutCollaborators(array $collaborators, array $invited): void
    {
        $this->store()->add(new CuratedList('L1', 'ada', new ListDefinition('Picks'), $collaborators, $this->at(), $this->at(), $invited), 200);

        self::assertSame([], $this->store()->find('L1')?->collaborators);
        self::assertSame([], $this->store()->find('L1')->invited);
    }

    public function testAListDeletedStaysDeletedWhenItIsUpdated(): void
    {
        $list = $this->list('L1', 'ada');
        $this->store()->delete('L1');

        $this->store()->update($list->withDefinition(new ListDefinition('Renamed'), $this->at('11:00')));

        self::assertNull($this->store()->find('L1'));
    }

    public function testAnUpdateKeepsTheCollaboratorsAddedMeanwhile(): void
    {
        $list = $this->list('L1', 'ada');
        $this->store()->invite('L1', 'bob', 20, $this->at());
        $this->store()->acceptInvitation('L1', 'bob', $this->at());

        $this->store()->update($list->withDefinition(new ListDefinition('Renamed'), $this->at('11:00')));

        self::assertSame(['bob'], $this->store()->find('L1')?->collaborators);
    }

    public function testAnOwnerOwnsNoMoreListsThanTheBound(): void
    {
        $this->list('L1', 'ada', 2);
        $this->list('L2', 'ada', 2);
        $this->list('L3', 'bob', 2);

        try {
            $this->list('L4', 'ada', 2);
            self::fail('A third list is past the bound.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame('The member "ada" owns 2 lists, the most one member owns: delete one first.', $listLimitReached->getMessage());
        }

        self::assertNull($this->store()->find('L4'));

        $this->store()->delete('L1');
        $this->list('L4', 'ada', 2);

        self::assertNotNull($this->store()->find('L4'));
    }

    public function testTheListsOfAnOwnerAndOfACollaboratorComeInTheOrderTheyWereMade(): void
    {
        // Lists made within the same second follow their identifiers, which a ULID orders by time.
        $this->list('L9', 'ada', at: '09:00');
        $this->list('L2', 'bob');
        $this->list('L3', 'ada');
        $this->list('L4', 'ada');
        $this->store()->invite('L4', 'cy', 20, $this->at());
        $this->store()->acceptInvitation('L4', 'cy', $this->at());
        $this->store()->invite('L4', 'bob', 20, $this->at());
        $this->store()->acceptInvitation('L4', 'bob', $this->at());
        $this->store()->invite('L9', 'bob', 20, $this->at());
        $this->store()->acceptInvitation('L9', 'bob', $this->at());

        self::assertSame(['L9', 'L3', 'L4'], $this->ids($this->store()->listsOf('ada')));
        self::assertSame(['L2'], $this->ids($this->store()->listsOf('bob')));
        self::assertSame(['L9', 'L4'], $this->ids($this->store()->listsWithCollaborator('bob')));
        self::assertSame([], $this->store()->listsWithCollaborator('ada'));
        self::assertSame([['bob'], ['cy', 'bob']], array_map(static fn (CuratedList $list): array => $list->collaborators, $this->store()->listsWithCollaborator('bob')));
    }

    public function testMembersAreInvitedOnceAndAcceptOnce(): void
    {
        $this->list('L1', 'ada');
        $this->list('L2', 'ada');

        self::assertTrue($this->store()->invite('L1', 'bob', 3, $this->at('11:00')));
        self::assertFalse($this->store()->invite('L1', 'bob', 3, $this->at('12:00')));
        self::assertTrue($this->store()->invite('L1', 'Bob', 3, $this->at('12:00')));
        self::assertTrue($this->store()->invite('L1', 'cy', 3, $this->at('12:00')));
        self::assertTrue($this->store()->invite('L2', 'cy', 3, $this->at('12:00')));

        $list = $this->store()->find('L1');
        self::assertSame([[], ['bob', 'Bob', 'cy']], [$list?->collaborators, $list?->invited]);
        self::assertEquals($this->at(), $list?->updatedAt);
        self::assertSame(['L1', 'L2'], $this->ids($this->store()->listsWithInvitation('cy')));
        self::assertSame([], $this->store()->listsWithCollaborator('cy'));

        // The collaborators come in the order they accepted.
        self::assertTrue($this->store()->acceptInvitation('L1', 'cy', $this->at('13:00')));
        self::assertTrue($this->store()->acceptInvitation('L1', 'bob', $this->at('14:00')));
        self::assertFalse($this->store()->acceptInvitation('L1', 'bob', $this->at('15:00')));
        self::assertFalse($this->store()->acceptInvitation('L1', 'dee', $this->at('15:00')));
        self::assertFalse($this->store()->acceptInvitation('L9', 'cy', $this->at('15:00')));

        $list = $this->store()->find('L1');
        self::assertSame([['cy', 'bob'], ['Bob']], [$list?->collaborators, $list?->invited]);
        self::assertEquals($this->at('14:00'), $list?->updatedAt);
        self::assertSame(['L2'], $this->ids($this->store()->listsWithInvitation('cy')));
        self::assertSame(['L1'], $this->ids($this->store()->listsWithCollaborator('cy')));
        self::assertFalse($this->store()->invite('L1', 'cy', 9, $this->at('16:00')));
    }

    public function testInvitationsCountTowardsTheBound(): void
    {
        $this->list('L1', 'ada');
        $this->store()->invite('L1', 'bob', 2, $this->at());
        $this->store()->acceptInvitation('L1', 'bob', $this->at());
        $this->store()->invite('L1', 'Bob', 2, $this->at());

        try {
            $this->store()->invite('L1', 'cy', 2, $this->at());
            self::fail('A third member is past the bound.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame('The list "L1" has 2 collaborators and invited members, the most one list has.', $listLimitReached->getMessage());
        }

        self::assertTrue($this->store()->removeCollaborator('L1', 'bob', $this->at('14:00')));
        self::assertFalse($this->store()->removeCollaborator('L1', 'bob', $this->at('15:00')));
        self::assertFalse($this->store()->removeCollaborator('L9', 'bob', $this->at('15:00')));
        self::assertEquals($this->at('14:00'), $this->store()->find('L1')?->updatedAt);
        self::assertTrue($this->store()->invite('L1', 'cy', 2, $this->at('16:00')));
        self::assertSame(['Bob', 'cy'], $this->store()->find('L1')?->invited);
    }

    public function testAnInvitationAndAPlaceAreRemovedApart(): void
    {
        $this->list('L1', 'ada');
        $this->list('L2', 'ada');

        foreach (['bob', 'cy', 'dee'] as $member) {
            $this->store()->invite('L1', $member, 20, $this->at());
            $this->store()->invite('L2', $member, 20, $this->at());
        }

        $this->store()->acceptInvitation('L1', 'bob', $this->at('11:00'));

        self::assertFalse($this->store()->removeInvitation('L1', 'bob'));
        self::assertFalse($this->store()->removeCollaborator('L1', 'cy', $this->at('12:00')));
        self::assertTrue($this->store()->removeInvitation('L1', 'cy'));
        self::assertFalse($this->store()->removeInvitation('L1', 'cy'));
        self::assertFalse($this->store()->removeInvitation('L9', 'cy'));

        $list = $this->store()->find('L1');
        self::assertSame([['bob'], ['dee']], [$list?->collaborators, $list?->invited]);
        self::assertEquals($this->at('11:00'), $list?->updatedAt);
        self::assertSame(['bob', 'cy', 'dee'], $this->store()->find('L2')?->invited);

        $this->store()->acceptInvitation('L1', 'dee', $this->at('13:00'));
        $this->store()->removeCollaborator('L1', 'bob', $this->at('14:00'));
        self::assertSame(['dee'], $this->store()->find('L1')?->collaborators);
    }

    public function testAMemberIsInvitedToAListThatIsThereOnly(): void
    {
        $this->expectExceptionObject(ListNotFound::for('L9'));

        $this->store()->invite('L9', 'bob', 20, $this->at());
    }

    public function testEntriesKeepTheirOrderAndAreFoundByIdentifierOrItem(): void
    {
        $this->list('L1', 'ada');
        $first = $this->entry('E1', 'L1', '1');
        $second = $this->entry('E2', 'L1', '2');
        $third = $this->entry('E3', 'L1', '3');

        self::assertEquals([$first, $second, $third], $this->store()->entriesOf('L1'));
        self::assertEquals($second, $this->store()->findEntry('L1', 'E2'));
        self::assertNull($this->store()->findEntry('L2', 'E2'));
        self::assertEquals($third, $this->store()->findEntryOfItem('L1', new ItemRef('game', '3')));
        self::assertNull($this->store()->findEntryOfItem('L1', new ItemRef('book', '3')));
        self::assertNull($this->store()->findEntryOfItem('L2', new ItemRef('game', '3')));

        $this->store()->reorder('L1', ['E3', 'E1', 'E2']);
        self::assertEquals([$third, $first, $second], $this->store()->entriesOf('L1'));

        $annotated = $first->withNote("Good.\nVery.", $this->at('11:00'), 'bob');
        $this->store()->saveEntry($annotated);
        self::assertEquals([$third, $annotated, $second], $this->store()->entriesOf('L1'));

        $this->store()->removeEntry('L1', 'E3');
        self::assertEquals([$annotated, $second], $this->store()->entriesOf('L1'));
        self::assertSame(2, $this->store()->countEntries('L1'));

        $fourth = $this->entry('E4', 'L1', '4');
        self::assertEquals([$annotated, $second, $fourth], $this->store()->entriesOf('L1'));
    }

    public function testAReorderKeepsAnEntryAddedMeanwhileLastAndOneRemovedMeanwhileGone(): void
    {
        $this->list('L1', 'ada');
        $first = $this->entry('E1', 'L1', '1');
        $second = $this->entry('E2', 'L1', '2');
        $this->entry('E3', 'L1', '3');
        $this->store()->removeEntry('L1', 'E3');
        $late = $this->entry('E4', 'L1', '4');

        $this->store()->reorder('L1', ['E3', 'E2', 'E1']);

        self::assertEquals([$second, $first, $late], $this->store()->entriesOf('L1'));
    }

    public function testAnEntryOfAnotherListIsNeitherMovedNorChanged(): void
    {
        $store = $this->store();
        $this->list('L1', 'ada');
        $this->list('L2', 'ada');
        $this->entry('E1', 'L1', '1');
        $this->entry('E2', 'L1', '2');
        $this->entry('E3', 'L2', '3');
        $this->entry('E4', 'L2', '4');

        $store->reorder('L1', ['E4', 'E2', 'E1']);
        $store->saveEntry(new Entry('E3', 'L1', new ItemRef('game', '3'), 'Moved', 'ada', $this->at(), $this->at('11:00')));

        self::assertSame(['E2', 'E1'], array_map(static fn (Entry $entry): string => $entry->id, $store->entriesOf('L1')));
        self::assertSame(['E3', 'E4'], array_map(static fn (Entry $entry): string => $entry->id, $store->entriesOf('L2')));
        self::assertSame('', $store->findEntry('L2', 'E3')?->note);
    }

    public function testAnUpdateChangesThatListOnly(): void
    {
        $store = $this->store();
        $first = $this->list('L1', 'ada');
        $second = $this->list('L2', 'ada');

        $store->update($first->withDefinition(new ListDefinition('Renamed'), $this->at('11:00')));

        self::assertSame('Renamed', $store->find('L1')?->definition->title);
        self::assertEquals($second, $store->find('L2'));
    }

    public function testANoteOfAnEntryRemovedMeanwhileIsNotWritten(): void
    {
        $this->list('L1', 'ada');
        $entry = $this->entry('E1', 'L1', '1');
        $this->store()->removeEntry('L1', 'E1');

        $this->store()->saveEntry($entry->withNote('Late.', $this->at('11:00'), 'ada'));

        self::assertSame([], $this->store()->entriesOf('L1'));
    }

    public function testAnItemIsOnAListOnce(): void
    {
        $this->list('L1', 'ada');
        $this->list('L2', 'ada');
        $this->entry('E1', 'L1', '1');
        $this->entry('E2', 'L2', '1');
        $this->store()->addEntry(new Entry('E3', 'L1', new ItemRef('book', '1'), '', 'ada', $this->at(), $this->at()), 10);

        $this->expectExceptionObject(InvalidCuratedList::because('The item is on this list already.'));

        $this->entry('E4', 'L1', '1');
    }

    public function testAListHoldsNoMoreEntriesThanTheBound(): void
    {
        $this->list('L1', 'ada');
        $this->entry('E1', 'L1', '1', max: 2);
        $this->entry('E2', 'L1', '2', max: 2);

        try {
            $this->entry('E3', 'L1', '3', max: 2);
            self::fail('A third entry is past the bound.');
        } catch (ListLimitReached $listLimitReached) {
            self::assertSame('The list "L1" holds 2 entries, the most one list holds.', $listLimitReached->getMessage());
        }

        self::assertSame(2, $this->store()->countEntries('L1'));
    }

    public function testAnEntryIsPutOnAListThatIsThereOnly(): void
    {
        $this->expectExceptionObject(ListNotFound::for('L9'));

        $this->entry('E1', 'L9', '1');
    }

    public function testTheListsHoldingAnItemAndTheEntriesOfAMemberAreFound(): void
    {
        $this->list('L1', 'ada');
        $this->list('L2', 'ada');
        $this->list('L3', 'bob');
        $mine = $this->entry('E1', 'L1', '1', 'bob');
        $this->entry('E2', 'L2', '2');
        $other = $this->entry('E3', 'L3', '1', 'bob');

        self::assertSame(['L1', 'L3'], $this->ids($this->store()->listsContaining(new ItemRef('game', '1'))));
        self::assertSame([], $this->store()->listsContaining(new ItemRef('game', '3')));
        self::assertEqualsCanonicalizing([$mine, $other], $this->store()->entriesAddedBy('bob'));
    }

    public function testForgettingAMemberRemovesTheirListsTheirPlacesAndTheirEntries(): void
    {
        $this->list('L1', 'bob', 1);
        $this->list('L2', 'ada');
        $this->store()->invite('L2', 'cy', 20, $this->at());
        $this->store()->acceptInvitation('L2', 'cy', $this->at());
        $this->store()->invite('L2', 'bob', 20, $this->at());
        $this->store()->acceptInvitation('L2', 'bob', $this->at());
        $this->store()->invite('L2', 'dee', 20, $this->at());
        $this->store()->acceptInvitation('L2', 'dee', $this->at());
        $this->store()->invite('L1', 'ada', 20, $this->at());
        $this->store()->acceptInvitation('L1', 'ada', $this->at());
        $this->entry('E1', 'L1', '1', 'ada');
        $kept = $this->entry('E2', 'L2', '1', 'ada');
        $this->entry('E3', 'L2', '2', 'bob');

        $this->list('L3', 'ada');
        $this->store()->invite('L3', 'cy', 20, $this->at());
        $this->store()->invite('L3', 'bob', 20, $this->at());
        $this->store()->invite('L3', 'dee', 20, $this->at());

        $this->store()->forget('bob');

        self::assertSame(['cy', 'dee'], $this->store()->find('L3')?->invited);
        self::assertNull($this->store()->find('L1'));
        self::assertSame([], $this->store()->entriesOf('L1'));
        self::assertSame([], $this->store()->listsWithCollaborator('ada'));
        self::assertSame(['cy', 'dee'], $this->store()->find('L2')?->collaborators);
        self::assertEquals($this->at(), $this->store()->find('L2')->updatedAt);
        self::assertEquals([$kept], $this->store()->entriesOf('L2'));
        self::assertSame([], $this->store()->entriesAddedBy('bob'));

        $this->list('L5', 'bob', 1);
        self::assertNotNull($this->store()->find('L5'));
    }

    public function testTheAuthorOfANoteIsKept(): void
    {
        $this->list('L1', 'ada');
        $written = new Entry('E1', 'L1', new ItemRef('game', '1'), 'Mine.', 'bob', $this->at(), $this->at());
        $this->store()->addEntry($written, 1000);
        self::assertSame('bob', $this->store()->findEntry('L1', 'E1')?->noteBy);

        $this->store()->saveEntry($written->withNote('Hers.', $this->at('11:00'), 'ada'));
        self::assertSame(['Hers.', 'ada'], [$this->store()->findEntry('L1', 'E1')?->note, $this->store()->findEntry('L1', 'E1')?->noteBy]);
    }

    public function testForgettingAMemberEmptiesTheNotesTheyWroteOnTheEntriesOfOthers(): void
    {
        $this->list('L1', 'ada');
        $theirs = $this->entry('E1', 'L1', '1', 'ada');
        $this->store()->saveEntry($theirs->withNote('By bob.', $this->at('11:00'), 'bob'));
        $kept = $this->entry('E2', 'L1', '2', 'ada')->withNote('By ada.', $this->at('11:00'), 'ada');
        $this->store()->saveEntry($kept);

        $this->store()->forget('bob');

        self::assertEquals([$theirs->withNote('', $this->at('11:00'), 'bob'), $kept], $this->store()->entriesOf('L1'));
    }

    public function testForgettingAnItemTakesItOffEveryList(): void
    {
        $this->list('L1', 'ada');
        $this->list('L2', 'bob');
        $this->entry('E1', 'L1', '1');
        $kept = $this->entry('E2', 'L1', '2');
        $this->entry('E3', 'L2', '1');

        $this->store()->forgetItem(new ItemRef('game', '1'));

        self::assertEquals([$kept], $this->store()->entriesOf('L1'));
        self::assertSame([], $this->store()->entriesOf('L2'));
    }

    protected function store(): CuratedListsStoreInterface
    {
        return $this->store ??= $this->newStore();
    }

    protected function at(string $time = '10:00'): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-12-04T'.$time.':00+00:00');
    }

    protected function list(string $id, string $owner, int $max = 200, string $at = '10:00'): CuratedList
    {
        $list = new CuratedList($id, $owner, new ListDefinition('List '.$id), [], $this->at($at), $this->at($at));
        $this->store()->add($list, $max);

        return $list;
    }

    protected function entry(string $id, string $list, string $item, string $addedBy = 'ada', int $max = 1000): Entry
    {
        $entry = new Entry($id, $list, new ItemRef('game', $item), '', $addedBy, $this->at(), $this->at());
        $this->store()->addEntry($entry, $max);

        return $entry;
    }

    /**
     * @param list<CuratedList> $lists
     *
     * @return list<string>
     */
    private function ids(array $lists): array
    {
        return array_map(static fn (CuratedList $list): string => $list->id, $lists);
    }
}
