<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use Phil\UxKitBundle\Application\TermHighlighter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TermHighlighter::class)]
final class TermHighlighterTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string|list<string>|null, string}>
     */
    public static function words(): iterable
    {
        yield 'without its accents nor its case' => ['L’École est ouverte', 'ecole', 'L’<mark>École</mark> est ouverte'];
        yield 'with accents the text lacks' => ['ECOLE', 'école', '<mark>ECOLE</mark>'];
        yield 'an accent on its own' => ["E\u{301}cole", 'ecole', "<mark>E\u{301}cole</mark>"];
        yield 'a ligature' => ['Une Œuvre', 'oeuvre', 'Une <mark>Œuvre</mark>'];
        yield 'other ligatures' => ['Cæsar, Straße', 'caesar strasse', '<mark>Cæsar</mark>, <mark>Straße</mark>'];
        yield 'a whole word only' => ['port, porte, export', 'port', '<mark>port</mark>, porte, export'];
        yield 'a digit is part of a word' => ['r2 r2d2', 'r2', '<mark>r2</mark> r2d2'];
        yield 'several, each time' => ['a b a', " b \u{a0}a ", '<mark>a</mark> <mark>b</mark> <mark>a</mark>'];
        yield 'a phrase, the longest first' => ['New York, New', ['New', ' New York '], '<mark>New York</mark>, <mark>New</mark>'];
        yield 'a term that reads as a pattern' => ['a.c abc a/c', ['a.c', 'a/c'], '<mark>a.c</mark> abc <mark>a/c</mark>'];
        yield 'HTML in the text and the term' => ['"R&D" <b>', ['r&d', ''], '&quot;<mark>R&amp;D</mark>&quot; &lt;b&gt;'];
        yield 'HTML before, inside and after' => ['<a&b>', ['a&b'], '&lt;<mark>a&amp;b</mark>&gt;'];
        yield 'none' => ['<a>', null, '&lt;a&gt;'];
        yield 'spaces alone' => ['a b', '  ', 'a b'];
        yield 'an empty text' => ['', 'a', ''];
        yield 'bytes that are not UTF-8' => ["a\xff", 'a', '<mark>a</mark>?'];
    }

    /**
     * @param string|list<string>|null $terms
     */
    #[DataProvider('words')]
    public function testTheWordsFound(string $text, string|array|null $terms, string $html): void
    {
        self::assertSame($html, new TermHighlighter()->highlight($text, $terms));
    }

    public function testInsideAWord(): void
    {
        self::assertSame('ex<mark>port</mark>er', new TermHighlighter()->highlight('exporter', 'port', false));
        // A half of a ligature marks it whole, and once.
        self::assertSame('<mark>œ</mark>uf <mark>e</mark>', new TermHighlighter()->highlight('œuf e', 'o e', false));
        self::assertSame('b<mark>œ</mark><mark>u</mark>f', new TermHighlighter()->highlight('bœuf', ['o', 'eu'], false));
    }
}
