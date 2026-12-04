<?php

declare(strict_types=1);

namespace Phil\Markup\Tests\Unit;

use Phil\Markup\Adapter\DefaultCompiler;
use Phil\Markup\Adapter\SanitizerPurifier;
use Phil\Markup\Level;
use Phil\Markup\Markup;
use Phil\Markup\MarkupFormat;
use Phil\Markup\Reader\Markdown\BlockParser;
use Phil\Markup\Reader\Markdown\InlineParser;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Markup\Reader\Markdown\Rule\AngleRule;
use Phil\Markup\Reader\Markdown\Rule\CodeSpanRule;
use Phil\Markup\Reader\Markdown\Rule\EscapeRule;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Raw HTML brought past the filter by an escaped `<` or by a code span, the shape of the bypasses fixed in
 * league/commonmark 2.10.8 and 2.10.9: this library has its own compiler, followed by a purifier, and neither lets the
 * HTML through. Below the level `all`, the compiler escapes raw HTML and the purifier keeps it as text; at `all`, the
 * compiler keeps raw HTML and the purifier removes what acts on the page.
 */
#[CoversClass(Markup::class)]
#[CoversClass(DefaultCompiler::class)]
#[CoversClass(SanitizerPurifier::class)]
#[CoversClass(MarkdownReader::class)]
#[CoversClass(BlockParser::class)]
#[CoversClass(InlineParser::class)]
#[CoversClass(EscapeRule::class)]
#[CoversClass(CodeSpanRule::class)]
#[CoversClass(AngleRule::class)]
final class EscapedHtmlTest extends TestCase
{
    private const string IMAGE = '<img src=x onerror=alert(1)>';

    /**
     * @return iterable<string, array{MarkupFormat, string}>
     */
    public static function bypasses(): iterable
    {
        $image = self::IMAGE;

        yield 'an escaped angle bracket' => [MarkupFormat::Markdown, '\<script>alert(1)</script>'];
        yield 'an escaped backslash before a tag' => [MarkupFormat::Markdown, '\\\<script>alert(1)</script>'];
        yield 'a backslash inside the tag' => [MarkupFormat::Markdown, '<\script>alert(1)</script>'];
        yield 'an escaped link' => [MarkupFormat::Markdown, '\<a href="javascript:alert(1)">x</a>'];
        yield 'an entity for the angle bracket' => [MarkupFormat::Markdown, '&lt;script>alert(1)</script>'];
        yield 'a tag after a code span' => [MarkupFormat::Markdown, '`x`'.$image];
        yield 'a tag in a code span' => [MarkupFormat::Markdown, '`'.$image.'`'];
        yield 'a tag after a code span of a backtick' => [MarkupFormat::Markdown, '`` ` ``<script>alert(1)</script>'];
        yield 'a code span holding the angle bracket' => [MarkupFormat::Markdown, '`<`script>alert(1)</script>'];
        yield 'a code span left open by an escaped backtick' => [MarkupFormat::Markdown, '\`<script>alert(1)</script>`'];
        yield 'a code span inside an attribute' => [MarkupFormat::Markdown, '<a href="`">`'.$image];
        yield 'a code span in the text of a link' => [MarkupFormat::Markdown, '[`'.$image.'`](/a)'.$image];
        yield 'the cells of a table' => [MarkupFormat::Markdown, "| a | b |\n|---|---|\n| `<script>` | \\".$image.' |'];
        yield 'BBCode, an inline code' => [MarkupFormat::BBCode, '[icode]'.$image.'[/icode]'.$image];
        yield 'BBCode, a code block' => [MarkupFormat::BBCode, '[code]'.$image.'[/code]'.$image];
        yield 'MediaWiki, nowiki' => [MarkupFormat::MediaWiki, '<nowiki><html></nowiki>'.$image];
        yield 'MediaWiki, code' => [MarkupFormat::MediaWiki, '<code>'.$image.'</code>'.$image];
        yield 'DokuWiki, monospace and nowiki' => [MarkupFormat::DokuWiki, "''".$image."''%%<html>%%".$image];
        yield 'Creole, nowiki and an escaped tag' => [MarkupFormat::Creole, '{{{'.$image.'}}}~<<html>>'.$image];
    }

    /**
     * Below `all`, no image or script of the source survives the compiler, and its text survives the purifier,
     * escaped; at every level, nothing that runs a script does.
     */
    #[DataProvider('bypasses')]
    public function testRawHtmlDoesNotPassByAnEscapeOrACodeSpan(MarkupFormat $format, string $source): void
    {
        $compiler = new DefaultCompiler();
        $markup = new Markup($compiler, SanitizerPurifier::defaultPolicies());

        foreach (Level::cases() as $level) {
            $html = $markup->toHtml($source, $format, $level);

            self::assertDoesNotMatchRegularExpression('/<(script|img)\b/i', $html, $level->value);
            self::assertDoesNotMatchRegularExpression('/\son[a-z]+\s*=/i', $html, $level->value);
            self::assertStringNotContainsStringIgnoringCase('javascript:alert(1)"', $html, $level->value);

            if (Level::All !== $level) {
                self::assertDoesNotMatchRegularExpression('/<(script|img)\b/i', $compiler->compileFor($source, $format, $level), $level->value);
                self::assertStringContainsString('&lt;', $html, $level->value);
            }
        }
    }

    /**
     * @return iterable<string, array{string, Level, string}>
     */
    public static function results(): iterable
    {
        yield 'an escaped angle bracket, forum' => ['\<script>alert(1)</script>', Level::Forum, '<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>'];
        yield 'an escaped angle bracket, all' => ['\<script>alert(1)</script>', Level::All, '<p>&lt;script&gt;alert(1)</p>'];
        yield 'an escaped backslash before a tag, forum' => ['\\\<script>alert(1)</script>', Level::Forum, '<p>\&lt;script&gt;alert(1)&lt;/script&gt;</p>'];
        yield 'an escaped backslash before a tag, all' => ['\\\<script>alert(1)</script>', Level::All, '<p>\</p>'];
        yield 'a tag after a code span, basic' => ['`x`'.self::IMAGE, Level::Basic, '<code>x</code>&lt;img src&#61;x onerror&#61;alert(1)&gt;'];
        yield 'a tag after a code span, all' => ['`x`'.self::IMAGE, Level::All, '<p><code>x</code></p>'];
        yield 'a tag in a code span, all' => ['`'.self::IMAGE.'`', Level::All, '<p><code>&lt;img src&#61;x onerror&#61;alert(1)&gt;</code></p>'];
        yield 'a code span holding the angle bracket, forum' => ['`<`script>alert(1)</script>', Level::Forum, '<p><code>&lt;</code>script&gt;alert(1)&lt;/script&gt;</p>'];
        yield 'a code span left open by an escaped backtick, all' => ['\`<script>alert(1)</script>`', Level::All, '<p>&#96;&#96;</p>'];
    }

    /**
     * What a page shows of a few of them, so that a change of the escapes is seen.
     */
    #[DataProvider('results')]
    public function testWhatAPageShows(string $source, Level $level, string $html): void
    {
        self::assertSame($html, new Markup(new DefaultCompiler(), SanitizerPurifier::defaultPolicies())->toHtml($source, MarkupFormat::Markdown, $level));
    }
}
