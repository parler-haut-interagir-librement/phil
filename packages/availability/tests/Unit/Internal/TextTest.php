<?php

declare(strict_types=1);

namespace Phil\Availability\Tests\Unit\Internal;

use Phil\Availability\Internal\Text;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Text::class)]
final class TextTest extends TestCase
{
    public function testALineHoldsNoBreak(): void
    {
        self::assertTrue(Text::isLine('ééééé', 5));
        self::assertFalse(Text::isLine('éééééé', 5));
        self::assertFalse(Text::isLine("a\tb", 5));
        self::assertFalse(Text::isLine("a\n", 5));
    }

    #[DataProvider('lines')]
    public function testAnyTextIsMadeOneLine(string $text, string $expected): void
    {
        self::assertSame($expected, Text::line($text, 5));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function lines(): iterable
    {
        yield 'short' => ['abc', 'abc'];
        yield 'as long as allowed' => ['ééééé', 'ééééé'];
        yield 'cut by characters' => ['éééééé', 'ééééé'];
        yield 'two lines' => ["a\r\nb", 'a b'];
        yield 'control characters around it' => ["\0\x07ab\x7F", 'ab'];
        yield 'cut on a space' => ['abcd efg', 'abcd'];
        yield 'spaces first' => ['   abcdef', 'abcde'];
        yield 'blank' => [" \t\n", ''];
        yield 'not UTF-8' => ["a\xFFb", 'a?b'];
    }
}
