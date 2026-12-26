<?php

declare(strict_types=1);

namespace Phil\CuratedListsBundle\Tests\Unit\Application;

use Phil\CuratedLists\CuratedLists;
use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\Exception\ListLimitReached;
use Phil\CuratedLists\Exception\ListNotFound;
use Phil\CuratedLists\InMemoryCuratedListsStore;
use Phil\CuratedLists\ItemRef;
use Phil\CuratedLists\ListDefinition;
use Phil\CuratedListsBundle\Application\ListAdditions;
use Phil\CuratedListsBundle\Tests\Unit\Fixture\Stage;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ListAdditions::class)]
final class ListAdditionsTest extends TestCase
{
    public function testARefusalInTheMiddleLeavesTheOtherAdditions(): void
    {
        $stage = new Stage();
        $first = $stage->list('ada', 'First');
        $holds = $stage->list('ada', 'Holds it', 'chess');
        $private = $stage->list('bob', 'His');
        $last = $stage->list('ada', 'Last');

        $refused = new ListAdditions($stage->lists)->add('ada', new ItemRef('game', 'chess'), ' Short ', [$first->id, $holds->id, $private->id, $last->id]);

        self::assertSame([$holds->id, $private->id], array_keys($refused));
        self::assertInstanceOf(InvalidCuratedList::class, $refused[$holds->id]);
        self::assertInstanceOf(ListNotFound::class, $refused[$private->id]);
        self::assertSame(['Short', 'Short', ''], [$stage->entry($first, 'chess')->note, $stage->entry($last, 'chess')->note, $stage->entry($holds, 'chess')->note]);
    }

    public function testANoteRefusedAddsNothing(): void
    {
        $stage = new Stage();
        $list = $stage->list();

        try {
            new ListAdditions($stage->lists)->add('ada', new ItemRef('game', 'chess'), str_repeat('a', 1001), [$list->id]);
            self::fail('The note is too long.');
        } catch (InvalidCuratedList) {
            self::assertSame([], $stage->games($list));
        }
    }

    public function testANewListStartsWithTheItem(): void
    {
        $stage = new Stage();
        new ListAdditions($stage->lists)->start('ada', new ItemRef('game', 'chess'), 'Mine', new ListDefinition('Games'));

        $lists = $stage->lists->listsOf('ada');
        self::assertCount(1, $lists);
        self::assertSame(['chess'], $stage->games($lists[0]));
        self::assertSame('Mine', $stage->entry($lists[0], 'chess')->note);
    }

    public function testANoteRefusedMakesNoList(): void
    {
        $stage = new Stage();

        try {
            new ListAdditions($stage->lists)->start('ada', new ItemRef('game', 'chess'), "a\0b", new ListDefinition('Games'));
            self::fail('The note holds a control character.');
        } catch (InvalidCuratedList) {
            self::assertSame([], $stage->lists->listsOf('ada'));
        }
    }

    public function testANewListIsNotKeptWithoutTheItem(): void
    {
        $stage = new Stage();
        $kept = $stage->list();
        // Another request fills the new list before the item reaches it.
        $stage->store->before('addEntry', static function (InMemoryCuratedListsStore $store): never {
            throw ListLimitReached::entries($store->listsOf('ada')[1]->id, CuratedLists::MAX_ENTRIES);
        });

        try {
            new ListAdditions($stage->lists)->start('ada', new ItemRef('game', 'chess'), '', new ListDefinition('New'));
            self::fail('The item is refused.');
        } catch (ListLimitReached) {
            self::assertEquals([$kept], $stage->lists->listsOf('ada'));
        }
    }
}
