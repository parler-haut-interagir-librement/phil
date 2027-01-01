<?php

declare(strict_types=1);

namespace Phil\EmailTemplatesBundle\Tests\Unit\Application;

use Phil\EmailTemplatesBundle\Application\Rendering\HtmlToText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Each construct between two pieces of text, where nothing else separates them.
 */
#[CoversClass(HtmlToText::class)]
final class HtmlToTextBoundariesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function constructs(): iterable
    {
        yield 'a rule' => ['a<hr>b', "a\n\n----\n\nb\n"];
        yield 'a paragraph' => ['a<p>b</p>c', "a\n\nb\n\nc\n"];
        yield 'a heading' => ['a<h2>b</h2>c', "a\n\nb\n\nc\n"];
        yield 'a bulleted list' => ['a<ul><li>b</li></ul>c', "a\n\n- b\n\nc\n"];
        yield 'a numbered list' => ['a<ol><li>b</li></ol>c', "a\n\n1. b\n\nc\n"];
        yield 'an item alone' => ['a<li>b</li>c', "a\n- b\nc\n"];
        yield 'preformatted text' => ['a<pre>b</pre>c', "a\n\nb\n\nc\n"];
        yield 'the rows of a data table' => ['<table><tr><td>a</td><td>b</td></tr><tr><td>c</td><td>d</td></tr></table>', "a | b\nc | d\n"];
        yield 'the cells of a layout table' => ['<table role="presentation"><tr><td>a</td><td>b</td></tr><tr><td>c</td></tr></table>', "a\nb\nc\n"];
        yield 'a trailing space in a cell' => ['<table><tr><td>a </td><td>b </td></tr></table>', "a | b\n"];
        yield 'a hidden cell' => ['<table><tr><td>a</td><td hidden>b</td><td>c</td></tr></table>', "a | c\n"];
        yield 'a first cell left out' => ['<table><tr><th data-text="skip">a</th><td>b</td><td>c</td></tr></table>', "b | c\n"];
        yield 'a hidden cell of a layout table' => ['<table role="presentation"><tr><td>a</td><td hidden>b</td><td>c</td></tr></table>', "a\nc\n"];
        yield 'a row whose cells are all hidden' => ['<table><tr><td>a</td></tr><tr><td hidden>b</td><td hidden>c</td></tr><tr><td>d</td></tr></table>', "a\nd\n"];
        yield 'a title outside the head' => ['<title>T</title>x', "x\n"];
        yield 'trailing spaces in preformatted lines' => ["<pre>a  \t\nb \t</pre>", "a\nb\n"];
        yield 'blank lines in preformatted text' => ["<pre>a\n\n\n\nb</pre>", "a\n\n\n\nb\n"];
        yield 'an indent that starts the email' => ['<pre>  a</pre>', "  a\n"];
        yield 'an indent after nothing but spaces' => ["<p> </p>\n<pre>  a</pre>", "  a\n"];
        yield 'preformatted text within preformatted text' => ["<pre>a<pre>b</pre>c\n\n\nd  e</pre>", "a\n\nb\n\nc\n\n\nd  e\n"];
        yield 'blank lines at the edges of preformatted text' => ["a<pre>\n\n \n  b\n\n\n</pre>c", "a\n\n  b\n\nc\n"];
        yield 'two preformatted blocks' => ["<pre>a\n\n\nb</pre>c<br><br><br>d<pre>e\n\n\nf</pre>", "a\n\n\nb\n\nc\n\nd\n\ne\n\n\nf\n"];
        yield 'preformatted text without text' => ["a<pre> \n\n\n </pre>b", "a\n\nb\n"];
        yield 'preformatted text in a cell' => ["<table><tr><td><pre>a\n\n\nb</pre></td><td>c</td></tr></table>", "a\n\n\nb\n\n | c\n"];
        yield 'an empty cell first' => ['<table><tr><td></td><td>b</td></tr></table>', "| b\n"];
        yield 'blank lines outside preformatted text' => ['a<br><br><br><br>b', "a\n\nb\n"];
        yield 'a link whose label is its address and a space' => ['<a href="https://example.com">https://example.com </a>', "https://example.com\n"];
        yield 'a link with a blank label' => ['x<a href="https://example.com"> </a>', "x https://example.com\n"];
        yield 'a link with spaces around its address' => ['<a href=" https://example.com ">go</a>', "go (https://example.com)\n"];
        yield 'an address in capitals' => ['<a href="HTTPS://EXAMPLE.COM">go</a>', "go (HTTPS://EXAMPLE.COM)\n"];
        yield 'an address that holds a scheme later' => ['<a href="/a?u=https://x.com">go</a>', "go\n"];
        yield 'a mailto in capitals' => ['<a href="MAILTO:ada@example.com"></a>', "ada@example.com\n"];
        yield 'a mailto held later in an address' => ['<a href="https://example.com/?to=mailto:a"></a>', "https://example.com/?to=mailto:a\n"];
    }

    #[DataProvider('constructs')]
    public function testAConstructBetweenTwoTexts(string $html, string $text): void
    {
        self::assertSame($text, HtmlToText::convert($html));
    }
}
