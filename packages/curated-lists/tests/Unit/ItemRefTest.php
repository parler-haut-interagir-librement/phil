<?php

declare(strict_types=1);

namespace Phil\CuratedLists\Tests\Unit;

use Phil\CuratedLists\Exception\InvalidCuratedList;
use Phil\CuratedLists\ItemRef;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ItemRef::class)]
#[CoversClass(InvalidCuratedList::class)]
final class ItemRefTest extends TestCase
{
    public function testAnItemIsATypeAndAnIdentifier(): void
    {
        $item = new ItemRef('game', '1817');

        self::assertSame('game', $item->type);
        self::assertSame('1817', $item->id);
        self::assertSame('game:1817', $item->key());
    }

    public function testTwoItemsAreEqualWhenTheirTypeAndIdentifierAre(): void
    {
        $item = new ItemRef('game', '1817');

        self::assertTrue($item->equals(new ItemRef('game', '1817')));
        self::assertFalse($item->equals(new ItemRef('book', '1817')));
        self::assertFalse($item->equals(new ItemRef('game', '1818')));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validItems(): iterable
    {
        yield 'one letter' => ['a', '1'];
        yield 'at the longest type' => [str_repeat('a', 32), '1'];
        yield 'with digits, dashes and underscores' => ['blog-post_2', '1'];
        yield 'an identifier with a colon and a slash' => ['url', 'https://example.com/a:b'];
        yield 'an identifier at the longest' => ['game', str_repeat('a', 191)];
        yield 'an accented identifier' => ['game', 'Éloïse'];
    }

    #[DataProvider('validItems')]
    public function testAnItemIsKeptAsGiven(string $type, string $id): void
    {
        $item = new ItemRef($type, $id);

        self::assertSame($type, $item->type);
        self::assertSame($id, $item->id);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidTypes(): iterable
    {
        yield 'empty' => [''];
        yield 'too long' => [str_repeat('a', 33)];
        yield 'uppercase' => ['Game'];
        yield 'starting with a digit' => ['2game'];
        yield 'starting with a dash' => ['-game'];
        yield 'with a colon' => ['game:x'];
        yield 'with a line break after' => ["game\n"];
    }

    #[DataProvider('invalidTypes')]
    public function testATypeIsRefused(string $type): void
    {
        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs('The type of an item is 1 to 32 lowercase letters, digits, "_" or "-", starting with a letter.');

        new ItemRef($type, '1');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidIdentifiers(): iterable
    {
        yield 'empty' => [''];
        yield 'blank' => [' '];
        yield 'too long' => [str_repeat('a', 192)];
        yield 'too long in bytes' => [str_repeat('é', 96)];
        yield 'a line break' => ["a\nb"];
        yield 'not UTF-8' => ["a\xff"];
    }

    #[DataProvider('invalidIdentifiers')]
    public function testAnIdentifierIsRefused(string $id): void
    {
        $this->expectException(InvalidCuratedList::class);
        $this->expectExceptionMessageIs('The identifier of an item is 1 to 191 bytes of printable UTF-8.');

        new ItemRef('game', $id);
    }
}
