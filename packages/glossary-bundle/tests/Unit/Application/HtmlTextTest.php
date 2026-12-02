<?php

declare(strict_types=1);

namespace Phil\GlossaryBundle\Tests\Unit\Application;

use Phil\GlossaryBundle\Application\Matching\HtmlText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(HtmlText::class)]
final class HtmlTextTest extends TestCase
{
    private const array SKIPPED = ['a' => true, 'code' => true, 'h2' => true];

    public function testAPlainTextIsOneRun(): void
    {
        self::assertSame([[0, 'A text &amp; more.']], HtmlText::runs('A text &amp; more.', self::SKIPPED));
        self::assertSame([], HtmlText::runs('', self::SKIPPED));
    }

    public function testTheRunsBetweenTagsKeepTheirOffsets(): void
    {
        $html = '<p class="x">One <em>two</em></p>three';

        self::assertSame([[13, 'One '], [21, 'two'], [33, 'three']], HtmlText::runs($html, self::SKIPPED));

        foreach (HtmlText::runs($html, self::SKIPPED) as [$offset, $text]) {
            self::assertSame($text, substr($html, $offset, \strlen($text)));
        }
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function fragments(): iterable
    {
        yield 'skipped element' => ['a <code>b</code> c', ['a ', ' c']];
        yield 'skipped element in uppercase' => ['a <CODE>b</Code> c', ['a ', ' c']];
        yield 'nested skipped elements' => ['a <code>b <code>c</code> d</code> e', ['a ', ' e']];
        yield 'other elements inside a skipped one' => ['a <h2>b <em>c</em> d</h2> e', ['a ', ' e']];
        yield 'element marked off' => ['a <div data-glossary="off">b <p>c</p></div> e', ['a ', ' e']];
        yield 'marked off with single quotes' => ["a <span data-glossary='off'>b</span> e", ['a ', ' e']];
        yield 'marked off without quotes' => ['a <span data-glossary=off>b</span> e', ['a ', ' e']];
        yield 'marked off in uppercase' => ['a <span DATA-GLOSSARY="OFF">b</span> e', ['a ', ' e']];
        yield 'marked off after another attribute' => ['a <span class="x" data-glossary = "off">b</span> e', ['a ', ' e']];
        yield 'marked on' => ['a <span data-glossary="on">b</span> e', ['a ', 'b', ' e']];
        yield 'another attribute ending the same' => ['a <span x-data-glossary="off">b</span> e', ['a ', 'b', ' e']];
        yield 'unquoted value longer than off' => ['a <span data-glossary=offset>b</span> e', ['a ', 'b', ' e']];
        yield 'off in another value' => ['a <span title="data-glossary=off">b</span> e', ['a ', 'b', ' e']];
        yield 'self-closing marked off' => ['a <span data-glossary="off"/>b', ['a ', 'b']];
        yield 'void element marked off' => ['a <img data-glossary="off" alt="">b', ['a ', 'b']];
        yield 'void skipped element' => ['a <br>b', ['a ', 'b']];
        yield 'self-closing skipped element' => ['a <code/>b', ['a ', 'b']];
        yield 'self-closing with space' => ['a <code />b', ['a ', 'b']];
        yield 'void inside skipped element' => ['<code>a <br> b</code> c', [' c']];
        yield 'unclosed skipped element' => ['a <code>b c', ['a ']];
        yield 'stray end tag' => ['a </code> b', ['a ', ' b']];
        yield 'comment' => ['a <!-- <code> b --> c', ['a ', ' c']];
        yield 'unclosed comment' => ['a <!-- b', ['a ']];
        yield 'doctype' => ['<!DOCTYPE html>a', ['a']];
        yield 'processing instruction' => ['<?xml version="1.0"?>a', ['a']];
        yield 'quoted greater-than in an attribute' => ['a <span title="b > c">d</span>', ['a ', 'd']];
        yield 'single-quoted greater-than' => ["a <span title='b > c'>d</span>", ['a ', 'd']];
        yield 'less-than not opening a tag' => ['a < b <3 c', ['a < b <3 c']];
        yield 'raw text element' => ['a <script>if (a<b) { x = "</p>"; }</script> b', ['a ', ' b']];
        yield 'raw text element with a tag inside' => ['a <textarea><code>x</textarea> b', ['a ', ' b']];
        yield 'self-closing raw text element' => ['a <script/>if (a<b) {}</script> b', ['a ', ' b']];
        yield 'unclosed raw text element' => ['a <style>p { }', ['a ']];
        yield 'raw text element inside a skipped one' => ['<code><script>"</code>"</script> x</code> y', [' y']];
        yield 'unterminated tag stops reading' => ['a <div title="x>b</div> c', ['a ']];
        yield 'unterminated end tag stops reading' => ['a </div b', ['a ']];
        yield 'element name with digits and colon' => ['a <h2>b</h2><svg:g>c</svg:g>', ['a ', 'c']];
    }

    /**
     * @param list<string> $texts
     */
    #[DataProvider('fragments')]
    public function testTheReadableRuns(string $html, array $texts): void
    {
        $runs = HtmlText::runs($html, self::SKIPPED);

        self::assertSame($texts, array_column($runs, 1));

        foreach ($runs as [$offset, $text]) {
            self::assertSame($text, substr($html, $offset, \strlen($text)));
        }
    }

    public function testRawTextElementsAreSkippedEvenWhenNotNamed(): void
    {
        self::assertSame([[0, 'a '], [25, ' b']], HtmlText::runs('a <title>x</title><p></p> b', []));
    }

    /**
     * @return iterable<string, array{string, list<string>}>
     */
    public static function moreFragments(): iterable
    {
        yield 'less-than before a tag' => ['a <<code>b</code> c', ['a <', ' c']];
        yield 'less-than before text then a tag' => ['a < b <em>c</em> d', ['a < b ', 'c', ' d']];
        yield 'raw text element in uppercase' => ['a <SCRIPT>x</SCRIPT> b', ['a ', ' b']];
        yield 'end tag of another element inside a skipped one' => ['a <code>b </em> c</code> d', ['a ', ' d']];
        yield 'start tag of another element inside a skipped one' => ['a <code>b <em> c</code> d', ['a ', ' d']];
        yield 'self-closing slash then a space' => ['a <code/ >b', ['a ', 'b']];
        yield 'unclosed tag after a read tag' => ['x <b>y</b> z <div title="x>q', ['x ', 'y', ' z ']];
    }

    /**
     * @param list<string> $texts
     */
    #[DataProvider('moreFragments')]
    public function testMoreReadableRuns(string $html, array $texts): void
    {
        $runs = HtmlText::runs($html, self::SKIPPED);

        self::assertSame($texts, array_column($runs, 1));

        foreach ($runs as [$offset, $text]) {
            self::assertSame($text, substr($html, $offset, \strlen($text)));
        }
    }
}
