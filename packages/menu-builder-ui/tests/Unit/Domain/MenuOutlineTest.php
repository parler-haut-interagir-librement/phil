<?php

declare(strict_types=1);

namespace Phil\MenuBuilderUi\Tests\Unit\Domain;

use JsonException;
use Phil\MenuBuilderUi\Domain\Enum\Move;
use Phil\MenuBuilderUi\Domain\Exception\InvalidOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\EntryPlace;
use Phil\MenuBuilderUi\Domain\ValueObject\MenuOutline;
use Phil\MenuBuilderUi\Domain\ValueObject\OutlineEntry;
use Phil\MenuBuilderUi\Tests\Unit\Outlines;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MenuOutline::class)]
#[CoversClass(EntryPlace::class)]
#[CoversClass(InvalidOutline::class)]
final class MenuOutlineTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string, Move, string, 4?: int}>
     */
    public static function moves(): iterable
    {
        yield 'up, with what is under both' => ['a0 b1 c0 d1 e0', 'c', Move::Up, 'c0 d1 a0 b1 e0'];
        yield 'up, among the children' => ['a0 b1 c2 d1', 'd', Move::Up, 'a0 d1 b1 c2'];
        yield 'down, with what is under both' => ['a0 b1 c0 d1 e0', 'a', Move::Down, 'c0 d1 a0 b1 e0'];
        yield 'down, to the end' => ['a0 b0 c1', 'a', Move::Down, 'b0 c1 a0'];
        yield 'in, under the entry above and after its children' => ['a0 b1 c0 d1 e0', 'c', Move::In, 'a0 b1 c1 d2 e0'];
        yield 'in, up to the last level' => ['a0 b0 c1', 'b', Move::In, 'a0 b1 c2', 3];
        yield 'in, whatever is deeper elsewhere' => ['a0 b0 c0 d1', 'b', Move::In, 'a0 b1 c0 d1', 2];
        yield 'out, the siblings that follow stay under the parent' => ['a0 b1 c2 d1 e0', 'b', Move::Out, 'a0 d1 b0 c1 e0'];
        yield 'out, at the end' => ['a0 b1 c2', 'c', Move::Out, 'a0 b1 c1'];
    }

    #[DataProvider('moves')]
    public function testAnEntryMovesWithWhatIsUnderIt(string $before, string $key, Move $move, string $after, int $levels = 5): void
    {
        self::assertSame($after, Outlines::written(Outlines::of($before)->move($key, $move, $levels)));
    }

    /**
     * @return iterable<string, array{string, string, Move, int}>
     */
    public static function stuck(): iterable
    {
        yield 'the first, up' => ['a0 b0', 'a', Move::Up, 5];
        yield 'the first child, up' => ['a0 b1', 'b', Move::Up, 5];
        yield 'the last, down' => ['a0 b0 c1', 'b', Move::Down, 5];
        yield 'the last child, down' => ['a0 b1 c0', 'b', Move::Down, 5];
        yield 'the only one, in' => ['a0', 'a', Move::In, 5];
        yield 'the first child, in' => ['a0 b1', 'b', Move::In, 5];
        yield 'too deep for the menu' => ['a0 b0', 'b', Move::In, 1];
        yield 'what is under it too deep for the menu' => ['a0 b0 c1', 'b', Move::In, 2];
        yield 'too deep for any menu' => ['a0 b0 c1 d2 e3 f4', 'b', Move::In, 9];
        yield 'at the top, out' => ['a0 b0', 'b', Move::Out, 5];
        yield 'unknown' => ['a0 b0', 'z', Move::Down, 5];
    }

    #[DataProvider('stuck')]
    public function testAnEntryThatCannotMoveLeavesTheSameOutline(string $before, string $key, Move $move, int $levels): void
    {
        $outline = Outlines::of($before);

        self::assertSame($outline, $outline->move($key, $move, $levels));
    }

    public function testNoMoveLosesAnEntryAndTheOppositeOneUndoesIt(): void
    {
        foreach (Outlines::all(5) as $written) {
            $outline = Outlines::of($written);

            foreach ($outline->entries as $entry) {
                foreach (Move::cases() as $move) {
                    $moved = $outline->move($entry->key, $move, 5);
                    $keys = array_column($moved->entries, 'key');
                    sort($keys);
                    self::assertSame(array_column($outline->entries, 'key'), $keys, $written);

                    $back = match ($move) {
                        Move::Up => Move::Down,
                        Move::Down => Move::Up,
                        Move::In => Move::Out,
                        Move::Out => null,
                    };

                    if ($moved !== $outline && $back instanceof Move) {
                        self::assertSame($written, Outlines::written($moved->move($entry->key, $back, 5)), $written.' '.$entry->key.' '.$move->value);
                    }
                }
            }
        }
    }

    public function testWhatWasUnderARemovedEntryGoesUpOneLevel(): void
    {
        $outline = Outlines::of('a0 b1 c2 d1 e0');

        self::assertSame('b0 c1 d0 e0', Outlines::written($outline->without('a')));
        self::assertSame('a0 c1 d1 e0', Outlines::written($outline->without('b')));
        self::assertSame('a0 b1 c2 d1', Outlines::written($outline->without('e')));
        self::assertSame($outline, $outline->without('z'));
    }

    public function testAnEntryIsAddedAtTheEndAtTheTop(): void
    {
        self::assertSame('a0 b1 c0', Outlines::written(Outlines::of('a0 b1')->with(OutlineEntry::of('c', depth: 3))));
    }

    public function testDepthsAreBroughtBackToWhatIsPossible(): void
    {
        $entries = Outlines::entries('a2 b4 c1 d3 e0');

        self::assertSame('a0 b1 c1 d2 e0', Outlines::written(MenuOutline::arranged($entries, 5)));
        self::assertSame('a0 b1 c1 d1 e0', Outlines::written(MenuOutline::arranged($entries, 2)));
        self::assertSame('a0 b0 c0 d0 e0', Outlines::written(MenuOutline::arranged($entries, 1)));
        self::assertSame('a0 b0 c0 d0 e0', Outlines::written(MenuOutline::arranged($entries, 0)));
        self::assertSame($entries[2], MenuOutline::arranged($entries, 5)->entries[2]);
    }

    public function testAPlaceIsAmongTheSiblings(): void
    {
        $outline = Outlines::of('a0 b1 c2 d1 e0');

        self::assertEquals(new EntryPlace(1, 2, 1, null), $outline->place('a'));
        self::assertEquals(new EntryPlace(2, 2, 1, null), $outline->place('e'));
        self::assertEquals(new EntryPlace(1, 2, 2, $outline->entries[0]), $outline->place('b'));
        self::assertEquals(new EntryPlace(2, 2, 2, $outline->entries[0]), $outline->place('d'));
        self::assertEquals(new EntryPlace(1, 1, 3, $outline->entries[1]), $outline->place('c'));
        self::assertNull($outline->place('z'));
    }

    public function testLevelsEntriesAndDestinationsAreRead(): void
    {
        $outline = MenuOutline::of(OutlineEntry::of('a', destination: 'home'), OutlineEntry::of('b', depth: 1), OutlineEntry::of('c', destination: 'help'), OutlineEntry::of('d', destination: 'home'));

        self::assertSame(2, $outline->levels());
        self::assertSame(0, MenuOutline::of()->levels());
        self::assertSame(['home', 'help'], $outline->destinations());
        self::assertSame($outline->entries[1], $outline->find('b'));
        self::assertNull($outline->find('z'));
    }

    public function testAMenuHasUpToTwoHundredEntries(): void
    {
        $entries = array_map(static fn (int $number): OutlineEntry => OutlineEntry::of((string) $number), range(1, 200));
        self::assertCount(200, MenuOutline::of(...$entries)->entries);

        try {
            MenuOutline::of(...$entries, ...[OutlineEntry::of('more')]);
            self::fail('201 entries are refused.');
        } catch (InvalidOutline $invalidOutline) {
            self::assertSame(['error.too_many', ['%limit%' => '200']], [$invalidOutline->translationKey(), $invalidOutline->translationParameters()]);
        }
    }

    public function testAKeyIsThereOnce(): void
    {
        $this->expectExceptionObject(InvalidOutline::because('Two entries have the key "a".'));
        MenuOutline::of(...Outlines::entries('a0 b0 a0'));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function orphans(): iterable
    {
        yield 'the first one' => ['a1', 'a'];
        yield 'two levels at once' => ['a0 b2', 'b'];
        yield 'after a shallower one' => ['a0 b1 c0 d2', 'd'];
    }

    #[DataProvider('orphans')]
    public function testAnEntryIsUnderAnother(string $written, string $key): void
    {
        $this->expectExceptionObject(InvalidOutline::because(\sprintf('The entry "%s" is under no entry.', $key)));
        Outlines::of($written);
    }

    public function testTheJsonGivesTheOutlineBack(): void
    {
        $outline = MenuOutline::of(OutlineEntry::of('a', ['en' => 'Home / "x"', 'fr' => 'Été'], 'page:1'), OutlineEntry::of('12', depth: 1));
        $json = '{"version":1,"entries":[{"key":"a","depth":0,"labels":{"en":"Home / \"x\"","fr":"Été"},"destination":"page:1"},{"key":"12","depth":1,"labels":{},"destination":null}]}';

        self::assertSame($json, $outline->toJson());
        self::assertEquals($outline, MenuOutline::fromJson($json));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadable(): iterable
    {
        yield 'not JSON' => ['{'];
        yield 'a text' => ['"entries"'];
        yield 'no version' => ['{"entries":[]}'];
        yield 'another version' => ['{"version":2,"entries":[]}'];
        yield 'no entries' => ['{"version":1}'];
        yield 'too deep' => ['{"version":1,"entries":[{"key":"a","depth":0,"labels":{"en":[["a"]]}}]}'];
        yield 'an entry that is a text' => ['{"version":1,"entries":["a"]}'];
        yield 'no key' => ['{"version":1,"entries":[{"depth":0,"labels":{}}]}'];
        yield 'a depth that is a text' => ['{"version":1,"entries":[{"key":"a","depth":"0","labels":{}}]}'];
        yield 'labels that are a text' => ['{"version":1,"entries":[{"key":"a","depth":0,"labels":"A"}]}'];
        yield 'labels that are a list' => ['{"version":1,"entries":[{"key":"a","depth":0,"labels":["A"]}]}'];
        yield 'a language that is a number' => ['{"version":1,"entries":[{"key":"a","depth":0,"labels":{"12":"A"}}]}'];
        yield 'a label that is a number' => ['{"version":1,"entries":[{"key":"a","depth":0,"labels":{"en":12}}]}'];
        yield 'a destination that is a number' => ['{"version":1,"entries":[{"key":"a","depth":0,"labels":{},"destination":12}]}'];
        yield 'too long' => ['{"version":1,"entries":[]}'.str_repeat(' ', 16_000_000 - 25)];
    }

    #[DataProvider('unreadable')]
    public function testAnotherJsonIsUnreadable(string $json): void
    {
        try {
            MenuOutline::fromJson($json);
            self::fail('It is refused.');
        } catch (InvalidOutline $invalidOutline) {
            self::assertSame('error.unreadable', $invalidOutline->translationKey());
        }
    }

    public function testAPlaceIsCountedUnderItsParentOnly(): void
    {
        $outline = Outlines::of('a0 b1 c0 d1 e2 f1');

        self::assertEquals(new EntryPlace(2, 2, 2, $outline->find('c')), $outline->place('f'));
    }

    public function testARefusalSaysWhyAndKeepsItsCause(): void
    {
        try {
            MenuOutline::fromJson('{"version":1,"entries":[{"key":"a","depth":0,"labels":{"en":["A"]}}]}');
            self::fail('It is refused.');
        } catch (InvalidOutline $invalidOutline) {
            self::assertSame('The outline is not JSON.', $invalidOutline->getMessage());
            self::assertInstanceOf(JsonException::class, $invalidOutline->getPrevious());
        }
    }

    public function testTheEntriesAreAListWhateverTheirKeys(): void
    {
        self::assertSame([0], array_keys(MenuOutline::of(...['x' => OutlineEntry::of('a')])->entries));
        self::assertSame([0], array_keys(MenuOutline::fromJson('{"version":1,"entries":{"x":{"key":"a","depth":0,"labels":{}}}}')->entries));
    }

    public function testAJsonOfTheLargestSizeIsRead(): void
    {
        self::assertSame([], MenuOutline::fromJson('{"version":1,"entries":[]}'.str_repeat(' ', 16_000_000 - 26))->entries);
    }
}
