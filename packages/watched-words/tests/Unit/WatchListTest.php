<?php

declare(strict_types=1);

namespace Phil\WatchedWords\Tests\Unit;

use ArrayIterator;
use Phil\WatchedWords\Action;
use Phil\WatchedWords\Evasion;
use Phil\WatchedWords\Exception\InvalidInput;
use Phil\WatchedWords\Internal\Folder;
use Phil\WatchedWords\WatchedWord;
use Phil\WatchedWords\WatchList;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(WatchList::class)]
#[UsesClass(WatchedWord::class)]
#[UsesClass(InvalidInput::class)]
#[UsesClass(Action::class)]
#[UsesClass(Evasion::class)]
#[UsesClass(Folder::class)]
final class WatchListTest extends TestCase
{
    public function testHoldsEntriesAllowedWordsAndEvasion(): void
    {
        $a = new WatchedWord('a', 'one', Action::Block);
        $b = new WatchedWord('b', 'two', Action::Flag);
        $list = new WatchList(new ArrayIterator([$a, $b]), [' scunthorpe ', 'scunthorpe', 'class'], Evasion::none());

        self::assertSame([$a, $b], $list->entries);
        self::assertSame(['scunthorpe', 'class'], $list->allowed);
        self::assertEquals(Evasion::none(), $list->evasion);
        self::assertCount(2, $list);
        self::assertSame($b, $list->get('b'));
        self::assertNull($list->get('c'));
    }

    public function testIsEmptyByDefault(): void
    {
        $list = new WatchList();

        self::assertSame([], $list->entries);
        self::assertSame([], $list->allowed);
        self::assertEquals(Evasion::all(), $list->evasion);
    }

    public function testRefusesTwoEntriesWithOneIdentifier(): void
    {
        try {
            new WatchList([new WatchedWord('a', 'one', Action::Block), new WatchedWord('a', 'two', Action::Block)]);
            self::fail('The list was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertSame('Two entries share the identifier "a".', $invalidInput->getMessage());
            self::assertSame('a', $invalidInput->entry);
        }
    }

    public function testHoldsUpTo10000Entries(): void
    {
        $entries = [];

        for ($i = 0; $i < 10_000; ++$i) {
            $entries[] = new WatchedWord((string) $i, 'word', Action::Flag);
        }

        self::assertCount(10_000, new WatchList($entries));

        $entries[] = new WatchedWord('last', 'word', Action::Flag);

        try {
            new WatchList($entries);
            self::fail('The list was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertSame('A watch list holds at most 10000 entries.', $invalidInput->getMessage());
            self::assertNull($invalidInput->entry);
        }
    }

    public function testAllowsUpTo10000Words(): void
    {
        $words = array_map(static fn (int $i): string => 'w'.$i, range(1, 10_000));
        self::assertCount(10_000, new WatchList([], $words)->allowed);

        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A watch list allows at most 10000 words.');
        new WatchList([], [...$words, 'more']);
    }

    public function testAnAllowedWordIsAWordsPattern(): void
    {
        try {
            new WatchList([], ['***']);
            self::fail('The list was accepted.');
        } catch (InvalidInput $invalidInput) {
            self::assertSame('Allowed words: A words pattern holds at least one letter or digit besides its stars.', $invalidInput->getMessage());
            self::assertNull($invalidInput->entry);
        }
    }

    public function testWithAddsOrReplacesInPlace(): void
    {
        $a = new WatchedWord('a', 'one', Action::Block);
        $b = new WatchedWord('b', 'two', Action::Flag);
        $newA = new WatchedWord('a', 'uno', Action::Hold);
        $list = new WatchList([$a], ['x'], Evasion::none());

        $added = $list->with($b);
        self::assertSame([$a, $b], $added->entries);
        self::assertSame(['x'], $added->allowed);
        self::assertEquals(Evasion::none(), $added->evasion);
        self::assertSame([$a], $list->entries);

        self::assertSame([$newA, $b], $added->with($newA)->entries);
    }

    public function testWithoutRemovesAnEntry(): void
    {
        $a = new WatchedWord('a', 'one', Action::Block);
        $b = new WatchedWord('b', 'two', Action::Flag);
        $c = new WatchedWord('c', 'three', Action::Flag);
        $list = new WatchList([$a, $b, $c], ['x'], Evasion::none());

        $without = $list->without('b');
        self::assertSame([$a, $c], $without->entries);
        self::assertSame(['x'], $without->allowed);
        self::assertEquals(Evasion::none(), $without->evasion);
        self::assertSame([$a, $b, $c], $list->without('d')->entries);
    }

    public function testAllowingAndWithEvasionGiveNewLists(): void
    {
        $a = new WatchedWord('a', 'one', Action::Block);
        $list = new WatchList([$a], ['x']);

        $allowing = $list->allowing('y', 'x');
        self::assertSame(['x', 'y'], $allowing->allowed);
        self::assertSame([$a], $allowing->entries);
        self::assertSame(['x'], $list->allowed);

        self::assertSame(['x', 'y', 'z', 'a', 'b', 'c'], $allowing->allowing('z', 'a')->allowing('b', 'c')->allowed);
        self::assertSame(['x', 'y', 'z', 'a'], $allowing->allowing('z', 'a')->allowed);

        $none = $allowing->withEvasion(Evasion::none());
        self::assertEquals(Evasion::none(), $none->evasion);
        self::assertSame([$a], $none->entries);
        self::assertSame(['x', 'y'], $none->allowed);
    }
}
