<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Internal;

use Phil\ContentArchive\Internal\FrontMatter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FrontMatter::class)]
final class FrontMatterTest extends TestCase
{
    /**
     * @param array{string, string}|null $parts
     */
    #[DataProvider('files')]
    public function testOnlyTheFirstTwoLinesAreBounds(string $file, ?array $parts): void
    {
        self::assertSame($parts, FrontMatter::split($file));
    }

    /**
     * @return iterable<string, array{string, array{string, string}|null}>
     */
    public static function files(): iterable
    {
        yield 'a text' => ["---\na: 1\n---\n\nTexte\n", ["a: 1\n", "Texte\n"]];
        yield 'a separator in the text' => ["---\na: 1\n---\n\nTexte\n\n---\n\nSuite\n", ["a: 1\n", "Texte\n\n---\n\nSuite\n"]];
        yield 'a text that starts with a separator' => ["---\na: 1\n---\n\n---\nTexte", ["a: 1\n", "---\nTexte"]];
        yield 'no text' => ["---\na: 1\n---", ["a: 1\n", '']];
        yield 'no field' => ["---\n---\nTexte", ['', 'Texte']];
        yield 'the lines of Windows and a mark of order' => ["\u{FEFF}---\r\na: 1\r\n---\r\n\r\nTexte\r\n", ["a: 1\n", "Texte\n"]];
        yield 'the lines of an old Mac' => ["---\ra: 1\r---\rTexte", ["a: 1\n", 'Texte']];
        yield 'a longer line' => ["---\na: 1\n----\nTexte", null];
        yield 'no end' => ["---\na: 1\n", null];
        yield 'a text alone' => ["Texte\n---\na: 1\n---\n", null];
        yield 'a space before' => [" ---\na: 1\n---\n", null];
        yield 'nothing' => ['', null];
    }

    /**
     * @param array<string, mixed> $fields
     */
    #[DataProvider('fields')]
    public function testFieldsReadBack(array $fields): void
    {
        $yaml = FrontMatter::write($fields);

        self::assertSame($fields, FrontMatter::read($yaml));
        self::assertSame([$yaml, 'x'], FrontMatter::split("---\n".$yaml."---\n\nx"));
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function fields(): iterable
    {
        yield 'texts YAML would read otherwise' => [['a' => '1', 'b' => 'true', 'c' => 'null', 'd' => '~', 'e' => '1.0', 'f' => '2026-12-23', 'g' => '2026-12-23T09:30:00Z', 'h' => '', 'i' => '0x1F', 'j' => 'yes', 'k' => '1e3', 'l' => '12:30', 'm' => '.inf']];
        yield 'signs of YAML' => [['a' => '- x', 'b' => '# x', 'c' => 'x: y', 'd' => '&x', 'e' => '*x', 'f' => '!!php/object x', 'g' => '| x', 'h' => "'x'", 'i' => '"x"', 'j' => '[x', 'k' => '{x', 'l' => '%x', 'm' => '@x', 'n' => '`x', 'o' => 'x # y', 'p' => ' x ', 'q' => '<<']];
        yield 'texts on several lines' => [['a' => "x\ny", 'b' => "x\n---\ny", 'c' => "---\n", 'd' => "x\r\ny", 'e' => "x\ty\u{0}z\u{85}\u{2028}"]];
        yield 'numbers and the others' => [['a' => 1, 'b' => 1.0, 'c' => 1.5, 'd' => true, 'e' => null, 'f' => -0.25, 'g' => \PHP_INT_MAX, 'h' => 1.0E+25]];
        yield 'lists and maps' => [['tags' => ['a', 'b'], 'none' => [], 'deep' => ['a' => ['b' => ['c' => ['d' => ['e' => ['2026-12-23', 1]]]]]], 'rows' => [['x' => 1], ['x' => 2]], 'keys' => ['un nom' => 1, 'true' => 2, '2026-12-23' => 3, 'a: b' => 4, '- c' => 5, '<<' => ['z' => 6]]]];
    }

    public function testTheFourthLevelIsOnOneLine(): void
    {
        self::assertSame("a:\n  b:\n    c:\n      d: { e: { f: 1 } }\n", FrontMatter::write(['a' => ['b' => ['c' => ['d' => ['e' => ['f' => 1]]]]]]));
    }

    /**
     * @param array<string, mixed>|string $fields
     */
    #[DataProvider('edited')]
    public function testFieldsAPersonWrote(string $yaml, array|string $fields): void
    {
        self::assertSame($fields, FrontMatter::read($yaml));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>|string}>
     */
    public static function edited(): iterable
    {
        yield 'dates without quotes' => ["a: 2026-12-23\nb: 2026-02-31\nc: 2026-12-23T09:30:00-05:00\nd: 2026-12-23 09:30:00 # note\ne: 2026-12-23 # note\n_f.g-1:\t2026-1-2  ", ['a' => '2026-12-23', 'b' => '2026-02-31', 'c' => '2026-12-23T09:30:00-05:00', 'd' => '2026-12-23 09:30:00', 'e' => '2026-12-23', '_f.g-1' => '2026-1-2']];
        yield 'dates deeper' => ["a:\n  - 2026-12-23\n  - 2026-12-23T09:30:00-05:00\n  - 2026-12-23T00:00:01Z", ['a' => ['2026-12-23', '2026-12-23T09:30:00-05:00', '2026-12-23T00:00:01+00:00']]];
        yield 'a date in quotes' => ["a: '2026-12-23'\nb: \"2026-12-23\"", ['a' => '2026-12-23', 'b' => '2026-12-23']];
        yield 'a date that starts a text' => ["a: 2026-12-23, demain\nb: 2026-12-23 demain", ['a' => '2026-12-23, demain', 'b' => '2026-12-23 demain']];
        yield 'a text' => ["a: >\n  x\n  y\n", ['a' => "x y\n"]];
        yield 'a text alone' => ['texte', 'The front matter is not a list of fields.'];
        yield 'nothing' => ['', 'The front matter is not a list of fields.'];
    }

    #[DataProvider('refused')]
    public function testWhatCannotBeRead(string $yaml, string $reason): void
    {
        $read = FrontMatter::read($yaml);

        self::assertIsString($read);
        self::assertStringContainsString($reason, $read);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refused(): iterable
    {
        yield 'no YAML' => ["a: [1\nb", 'at line 2'];
        yield 'an alias' => ["a: &x [1]\nb: *x", 'Aliases are disabled'];
        yield 'a PHP object' => ['a: !php/object O:8:"stdClass":0:{}', 'bject'];
        yield 'a PHP constant' => ['a: !php/const PHP_VERSION', 'onstant'];
        yield 'a custom tag' => ['a: !x 1', '!x'];
        yield 'too long' => [str_repeat('#', 262_145), 'The front matter is longer than 262144 bytes.'];
        yield 'too many values' => ['a: ['.str_repeat('1,', 20_000).'1]', 'The front matter holds more than 20000 values.'];
        yield 'too deep' => ['a: '.str_repeat('[', 2000).str_repeat(']', 2000), 'nest'];
    }

    public function testAsMuchAsAllowed(): void
    {
        self::assertSame(['a' => 1], FrontMatter::read('a: 1 '.str_repeat('#', 262_139)));
        self::assertSame(['a' => array_fill(0, 20_000, 1)], FrontMatter::read('a: ['.str_repeat('1,', 19_999).'1]'));
    }
}
