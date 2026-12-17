<?php

declare(strict_types=1);

namespace Phil\ContentTemplates\Tests\Unit;

use Phil\ContentTemplates\Format;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Format::class)]
final class FormatTest extends TestCase
{
    public function testTextWritesValuesAsTheyAre(): void
    {
        self::assertSame("*a* <b> [c](d)\n  # e", Format::Text->escape("*a* <b> [c](d)\n  # e"));
    }

    public function testHtmlEscapesMarkupAndQuotes(): void
    {
        self::assertSame('&lt;a href=&quot;x&quot;&gt;Tom &amp; Jerry&apos;s&lt;/a&gt;', Format::Html->escape('<a href="x">Tom & Jerry\'s</a>'));
        self::assertSame("\u{FFFD}", Format::Html->escape("\xFF"));
    }

    public function testUjoWritesValuesAsTheTextOfInlineHtml(): void
    {
        self::assertSame('&lt;b&gt;Tom &amp; Jerry&apos;s&lt;/b&gt; www.a.org', Format::Ujo->escape("<b>Tom & Jerry's</b> www.a.org"));
        self::assertSame("\u{FFFD}", Format::Ujo->escape("\xFF"));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function markdown(): iterable
    {
        yield 'plain text unchanged' => ['Jean-Paul, 3.5 kg: fine (yes).', 'Jean-Paul, 3.5 kg: fine (yes).'];
        yield 'link' => ['[click](https://example.com)', '\[click\](https\://example.com)'];
        yield 'image' => ['![x](y)', '\!\[x\](y)'];
        yield 'emphasis' => ['*a* _b_ ~c~', '\*a\* \_b\_ \~c\~'];
        yield 'code' => ['`rm -rf`', '\`rm -rf\`'];
        yield 'html and autolink' => ['<script> <https://x>', '\<script\> \<https\://x\>'];
        yield 'bare web addresses' => ['www.a.org HTTP://b.org https://c.org ftp://d.org', 'www\.a.org HTTP\://b.org https\://c.org ftp\://d.org'];
        yield 'bare address after a delimiter' => ['_WWW.a.org (https://b.org)', '\_WWW\.a.org (https\://b.org)'];
        yield 'bare email address' => ['ana@example.com, mailto:bo@x.ca', 'ana\@example.com, mailto:bo\@x.ca'];
        yield 'scheme without slashes' => ['http: www', 'http: www'];
        yield 'entity' => ['&copy;', '\&copy;'];
        yield 'table cell and braces' => ['a | b {c}', 'a \| b \{c\}'];
        yield 'backslash' => ['a\\b', 'a\\\\b'];
        yield 'heading' => ['# Title', '\# Title'];
        yield 'list items' => ["- a\n+ b\n* c", "\\- a\n\\+ b\n\\* c"];
        yield 'setext underline' => ["a\n===", "a\n\\==="];
        yield 'ordered list' => ["1. one\n12) two", "1\\. one\n12\\) two"];
        yield 'number in a sentence' => ['On 1. May', 'On 1. May'];
        yield 'quote' => ['> quoted', '\> quoted'];
        yield 'indented line' => ["a\n    code\n\tb", "a\n\u{00A0}\u{00A0}\u{00A0}\u{00A0}code\n\u{00A0}b"];
        yield 'indented heading' => ['  # x', "\u{00A0}\u{00A0}\\# x"];
        yield 'indented number' => ['  3. x', "\u{00A0}\u{00A0}3\\. x"];
        yield 'dash inside a line' => ['a - b', 'a - b'];
        yield 'ten digits are no list' => ['1234567890. x', '1234567890. x'];
    }

    #[DataProvider('markdown')]
    public function testMarkdownEscapesWhatWouldBecomeMarkup(string $value, string $escaped): void
    {
        self::assertSame($escaped, Format::Markdown->escape($value));
    }

    public function testTheValues(): void
    {
        self::assertSame('text', Format::Text->value);
        self::assertSame('markdown', Format::Markdown->value);
        self::assertSame('html', Format::Html->value);
        self::assertSame('ujo', Format::Ujo->value);
    }
}
