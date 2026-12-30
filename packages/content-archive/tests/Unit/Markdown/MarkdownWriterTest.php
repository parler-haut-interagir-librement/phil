<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Tests\Unit\Markdown;

use Phil\ContentArchive\Internal\BlockWriter;
use Phil\ContentArchive\Internal\InlineWriter;
use Phil\ContentArchive\Internal\ListWriter;
use Phil\ContentArchive\Internal\Simplifications;
use Phil\ContentArchive\Markdown\MarkdownText;
use Phil\ContentArchive\Markdown\MarkdownWriter;
use Phil\ContentArchive\Tests\Unit\Fixture\InlineText;
use Phil\ContentArchive\Tests\Unit\Fixture\Samples;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Ujo\Block;
use Phil\Ujo\Document;
use Phil\Ujo\Text\PlainText;
use Phil\Ujo\Ujo;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * The Markdown of a document, and what phil/markup reads back of it.
 *
 * @phpstan-type Data array<string, mixed>
 */
#[CoversClass(MarkdownWriter::class)]
#[CoversClass(MarkdownText::class)]
#[CoversClass(BlockWriter::class)]
#[CoversClass(ListWriter::class)]
#[CoversClass(InlineWriter::class)]
#[CoversClass(Simplifications::class)]
final class MarkdownWriterTest extends TestCase
{
    /**
     * @param list<array{0: string, 1: Data, 2?: Data}> $blocks the type, the data and the tunes of each block
     */
    #[DataProvider('faithful')]
    public function testWhatMarkdownHasAFormForReadsBack(array $blocks, string $markdown): void
    {
        $document = $this->document($blocks);
        $written = new MarkdownWriter()->write($document);

        self::assertSame($markdown, $written->text);
        self::assertSame([], $written->simplified);
        self::assertSame($this->seen($document), $this->seen(new MarkdownReader()->read("\n".$written->text)->document));
    }

    /**
     * @return iterable<string, array{list<array{0: string, 1: Data, 2?: Data}>, string}>
     */
    public static function faithful(): iterable
    {
        $text = static fn (string $html): array => ['paragraph', ['text' => $html]];
        $code = static fn (string $code): array => ['code', ['code' => $code, 'language' => 'php']];
        $image = static fn (string $url, string $alt, string $caption): array => ['image', ['file' => ['url' => $url], 'alt' => $alt, 'caption' => $caption, 'withBorder' => false, 'withBackground' => false, 'stretched' => false]];

        yield 'nothing' => [[], ''];
        yield 'the title of a link, its brackets and its address' => [[$text('Lire <a href="https://e.example/x(1)?a=1&amp;b=2">Édition [révisée]</a>.')], "Lire [Édition \\[révisée\\]](<https://e.example/x(1)?a=1&amp;b=2>).\n"];
        yield 'signs of Markdown' => [[$text('*a* _b_ `c` [d](e) &amp; &lt;b&gt; ~~f~~ ==g== # {h|i} \\ !')], "\\*a\\* \\_b\\_ \\`c\\` \\[d\\](e) \\& \\<b\\> \\~\\~f\\~\\~ \\=\\=g\\=\\= \\# \\{h\\|i\\} \\\\ !\n"];
        yield 'lines that would start a block' => [
            [$text('---'), $text('+ a'), $text('- a'), $text('12. a'), $text('3) a'), $text(': a'), $text('&gt; a'), $text('=== a'), $text('= a'), $text('# a'), $text('::: note'), $text('[TOC]'), $text('| a | b |'), $text('1986 fut'), $text('[a]: https://e.example/')],
            "\\---\n\n\\+ a\n\n\\- a\n\n12\\. a\n\n3\\) a\n\n\\: a\n\n\\> a\n\n\\=\\=\\= a\n\n\\= a\n\n\\# a\n\n\\::: note\n\n\\[TOC\\]\n\n\\| a \\| b \\|\n\n1986 fut\n\n\\[a\\]\\: https\\://e.example/\n",
        ];
        yield 'the same after a line break' => [[$text('a<br>- b<br>1. c<br>=<br>d')], "a\\\n\\- b\\\n1\\. c\\\n\\=\\\nd\n"];
        yield 'an address in the text is no link' => [[$text('https://e.example, _www.e.example, xhttp://a www')], "https\\://e.example, \\_www\\.e.example, xhttp://a www\n"];
        yield 'separators, the first one included' => [[['delimiter', []], $text('a'), ['delimiter', []]], "***\n\na\n\n***\n"];
        yield 'marks' => [[$text('<b>a</b> <i>b</i> <s>c</s> <mark>d</mark> <code>e</code>')], "**a** *b* ~~c~~ ==d== `e`\n"];
        yield 'an emphasis alone' => [[$text('mot<i>b</i>mot')], "mot*b*mot\n"];
        yield 'an emphasis beside a line break' => [[$text('a<br><i>b</i><br>c')], "a\\\n*b*\\\nc\n"];
        yield 'an emphasis around a bold text' => [[$text('<i>a <b>b</b> c</i>')], "_a **b** c_\n"];
        yield 'a mark that starts a line' => [[$text('<mark>=a=</mark> b')], "==\\=a\\=== b\n"];
        yield 'a mark between a punctuation and a letter' => [[$text('<b>Note.</b>Texte'), $text('mot<b>(x)</b>'), $text('<b><a href="https://e.example/">a</a></b>é'), $text('foo<b><code>x</code></b>')], "**Note.**&#84;exte\n\nmo&#116;**(x)**\n\n**[a](https://e.example/)**&#233;\n\nfo&#111;**`x`**\n"];
        yield 'an emphasis beside another mark' => [[$text('a<em>b</em><b>c</b>')], "&#97;_b_**c**\n"];
        yield 'an exclamation mark before a link' => [[$text('Bravo !<a href="https://e.example/">ici</a>')], "Bravo \\![ici](https://e.example/)\n"];
        yield 'codes with backquotes' => [[$text('<code>a`b</code> <code>`</code> <code> c </code> <code>a``b*</code> <code>`d</code> <code>e`</code>')], "``a`b`` `` ` `` `  c  ` ```a``b*``` `` `d `` `` e` ``\n"];
        yield 'a no-break space beside a mark' => [[$text("a\u{a0}<b>x</b>\u{a0}b")], "a\u{a0}**x**\u{a0}b\n"];
        yield 'entities' => [[$text('&amp;copy; &copy; &amp;#65;')], "\\&copy; © \\&\\#65;\n"];
        yield 'a ruby' => [[$text('a <ruby>漢字<rp>(</rp><rt>かんじ</rt><rp>)</rp></ruby> b')], "a {漢字|かんじ} b\n"];
        yield 'an emphasis inside a mark' => [[$text('<b><i>a</i>b</b>')], "**_a_&#98;**\n"];
        yield 'a code that starts or ends with a space' => [[$text('a <code> b</code> <code>c </code>')], "a ` b` `c `\n"];
        yield 'the longest ruby' => [[$text('<ruby>'.str_repeat('漢', 100).'<rp>(</rp><rt>'.str_repeat('か', 100).'</rt><rp>)</rp></ruby>')], '{'.str_repeat('漢', 100).'|'.str_repeat('か', 100)."}\n"];
        yield 'a ruby and a code in a heading' => [[['header', ['text' => '<ruby>漢<rp>(</rp><rt>k</rt><rp>)</rp></ruby> <code>a|b</code>', 'level' => 2], ['anchor' => ['anchor' => 'x']]]], "## {漢|k} `a|b` {#x}\n"];
        yield 'an empty item' => [[self::list('unordered', ['', 'a'])], "-\n- a\n"];
        yield 'an item with an empty line' => [[self::list('unordered', ['a<br><br>b'])], "- a\\\n  \\\n  b\n"];
        yield 'a heading with its anchor' => [[['header', ['text' => 'Un # <b>deux</b>', 'level' => 3], ['anchor' => ['anchor' => 'ancre']]]], "### Un \\# **deux** {#ancre}\n"];
        yield 'headings of the first and last levels' => [[['header', ['text' => 'a', 'level' => 1], ['anchor' => ['anchor' => 'a']]], ['header', ['text' => 'b', 'level' => 6], ['anchor' => ['anchor' => 'b']]]], "# a {#a}\n\n###### b {#b}\n"];
        yield 'lists that follow each other' => [
            [self::list('unordered', ['a']), self::list('unordered', ['b']), self::list('unordered', ['c']), $text('x'), self::list('unordered', ['d'])],
            "- a\n\n* b\n\n- c\n\nx\n\n- d\n",
        ];
        yield 'numbered lists' => [[self::list('ordered', ['a', 'b' => ['c', 'd'], 'e'], ['start' => 9]), self::list('ordered', ['f'])], "9. a\n10. b\n    1. c\n    2. d\n11. e\n\n1) f\n"];
        yield 'a list from zero, and one from the last number' => [[self::list('ordered', ['a'], ['start' => 0]), $text('x'), self::list('ordered', ['a'], ['start' => 999_999_999])], "0. a\n\nx\n\n999999999. a\n"];
        yield 'items that would start a block' => [[self::list('unordered', ['- a', '[ ] b', '# c', 'd<br>e'])], "- \\- a\n- \\[ \\] b\n- \\# c\n- d\\\n  e\n"];
        yield 'a list of five levels' => [[self::list('unordered', ['a' => ['b' => ['c' => ['d' => ['e']]]]])], "- a\n  - b\n    - c\n      - d\n        - e\n"];
        yield 'a list with boxes, one empty' => [[['list', ['style' => 'checklist', 'meta' => [], 'items' => [self::item('a', true), self::item('', false), self::item('b<br>c', false)]]]], "- [x] a\n- [ ] \n- [ ] b\\\n  c\n"];
        yield 'a quote' => [[['quote', ['text' => '- a<br>b', 'caption' => '', 'alignment' => 'left']]], "> \\- a\\\n> b\n"];
        yield 'a warning' => [[['warning', ['title' => 'Attention *', 'message' => 'a<br>b']]], "::: warning Attention \\*\n\na\\\nb\n\n:::\n"];
        yield 'alerts' => [[['alert', ['type' => 'success', 'align' => 'left', 'text' => '- a']]], "::: success\n\n\\- a\n\n:::\n"];
        yield 'notes in notes' => [[self::box('note', 'A', self::box('descriptive', 'B', self::list('unordered', ['x']), $text('y')))], "::: note A\n\n::: descriptive B\n\n- x\n\ny\n\n:::\n\n:::\n"];
        yield 'a wide block and a container' => [[['wide', ['blocks' => self::blocks([$text('a')], 'w')]], ['container', ['classes' => ['un', 'deux'], 'blocks' => self::blocks([$text('b')], 'c')]]], "::: wide\n\na\n\n:::\n\n::: {.un .deux}\n\nb\n\n:::\n"];
        yield 'an image' => [[$image('https://e.example/a%20(1).png', 'Plan [x]', 'Un &quot;titre&quot; \\ &amp;amp; fin')], "![Plan \\[x\\]](<https://e.example/a%20(1).png> \"Un &quot;titre&quot; \\\\ &amp;amp; fin\")\n"];
        yield 'a code' => [[$code("a\n\n  b\t*c*")], "```php\na\n\n  b\t*c*\n```\n"];
        yield 'a code that shows a code' => [[$code("x ````\n  ```\ny\n ````` z")], "``````php\nx ````\n  ```\ny\n ````` z\n``````\n"];
        yield 'colons that pair in a code' => [[self::box('note', 'A', $code("::: note\n:::"))], "::: note A\n\n```php\n::: note\n:::\n```\n\n:::\n"];
        yield 'a table' => [[['table', ['withHeadings' => true, 'content' => [['a|b', '<code>c|d</code>'], ['<b>e</b>', ''], ['f', 'g']]]]], "| a\\|b | `c\\|d` |\n| --- | --- |\n| **e** |  |\n| f | g |\n"];
        yield 'definitions' => [[['definitionList', ['items' => [['term' => '2. a', 'definitions' => ['- b', ': c']], ['term' => ': d', 'definitions' => ['e']]]]]], "2\\. a\n: - b\n: : c\n\n\\: d\n: e\n"];
        yield 'page and column' => [[['pageBreak', []], ['columnBreak', []], ['toc', ['title' => '', 'depth' => 3, 'wide' => false]]], "\\page\n\n\\column\n\n[TOC]\n"];
    }

    /**
     * @param list<array{0: string, 1: Data, 2?: Data}> $blocks
     * @param list<string>                              $simplified
     */
    #[DataProvider('simplified')]
    public function testWhatMarkdownSimplifiesIsNamed(array $blocks, string $markdown, array $simplified): void
    {
        $written = new MarkdownWriter()->write($this->document($blocks));

        self::assertSame($markdown, $written->text);
        self::assertSame($simplified, $written->simplified);
    }

    /**
     * @return iterable<string, array{list<array{0: string, 1: Data, 2?: Data}>, string, list<string>}>
     */
    public static function simplified(): iterable
    {
        $text = static fn (string $html): array => ['paragraph', ['text' => $html]];
        $code = static fn (string $code): array => ['code', ['code' => $code, 'language' => 'php']];
        $inside = static fn (string $html): array => self::blocks([$text($html)], 'in'.\strlen($html).trim($html, '<b/>'));
        $image = static fn (array $data): array => ['image', $data + ['file' => ['url' => 'https://e.example/a.png'], 'caption' => '', 'withBorder' => false, 'withBackground' => false, 'stretched' => false]];

        yield 'inline elements' => [[$text('<u class="cdx-underline">a</u> H<sub>2</sub>O x<sup>2</sup>')], "a H2O x2\n", ['inline.sub', 'inline.sup', 'inline.u']];
        yield 'an element after a sign' => [[$text('*<u class="cdx-underline">b</u>')], "\\*b\n", ['inline.u']];
        yield 'rubies' => [[$text('<ruby>abc<rt>x</rt></ruby> <ruby>漢<rt>k</rt>字<rt>j</rt></ruby> <ruby>漢 字<rt>k</rt></ruby> <ruby>漢<rt>k|</rt></ruby>')], "abc (x) 漢字 (k j) 漢 字 (k) 漢 (k\\|)\n", ['inline.ruby']];
        yield 'rubies on several lines or too long' => [[$text("<ruby>漢\n<rt>\nk</rt></ruby> <ruby>".str_repeat('漢', 101).'<rt>k</rt></ruby> <ruby>漢<rt>'.str_repeat('か', 101).'</rt></ruby>')], '{漢|k} '.str_repeat('漢', 101).' (k) 漢 ('.str_repeat('か', 101).")\n", ['inline.ruby']];
        yield 'an anchor and a tune' => [[['paragraph', ['text' => 'a'], ['anchor' => ['anchor' => 'x']]], ['header', ['text' => 'b', 'level' => 2], ['alignment' => ['alignment' => 'center']]]], "a\n\n## b\n", ['tune.alignment', 'tune.anchor']];
        yield 'a line break in a heading' => [[['header', ['text' => ' a<br>b ', 'level' => 2]]], "## a b\n", ['inline.br']];
        yield 'a line break in a link' => [[$text('<a href="https://e.example/">a<br>b</a>')], "[a b](https://e.example/)\n", ['inline.br']];
        yield 'a bracket in a code of a link' => [[$text('<a href="https://e.example/"><b><code>a[0]*</code></b></a> <code>b[1]</code>')], "[**a\\[0\\]\\***](https://e.example/) `b[1]`\n", ['inline.code']];
        yield 'a code that ends with a backslash before another' => [[$text('<b><code>a\\</code></b><b><code>b</code></b>')], "**` a\\ ` `b`**\n", ['inline.code']];
        yield 'an address across an underline' => [[$text('https:<u class="cdx-underline">//e.example</u>'), $text('HTTP:/<u class="cdx-underline">/e.example</u>'), $text('(ww<u class="cdx-underline">w.e.example</u>)'), $text('xhttp:<u class="cdx-underline">//e.example</u>'), $text('https: a<u class="cdx-underline">//e.example</u>'), $text('h<u class="cdx-underline">tml</u>')], "https:&#47;/e.example\n\nHTTP:/&#47;e.example\n\n(ww&#119;.e.example)\n\nxhttp://e.example\n\nhttps: a//e.example\n\nhtml\n", ['inline.u']];
        yield 'marks that touch inside an underline' => [[$text('<b><i>a</i></b><u class="cdx-underline"><b>b</b>x</u>')], "**_a_&#98;**&#120;\n", ['inline.u']];
        yield 'two codes through their marks' => [[$text('<b><code>a</code></b><code>b</code>'), $text('<s><code>a</code></s><s><code>b</code></s>')], "**`a`**`b`\n\n~~`a` `b`~~\n", ['inline.code']];
        yield 'tunes' => [[['paragraph', ['text' => 'a'], ['alignment' => ['alignment' => 'center']]]], "a\n", ['tune.alignment']];
        yield 'a quote' => [[['quote', ['text' => 'a', 'caption' => 'Ana', 'alignment' => 'center']]], "> a\n>\n> — Ana\n", ['quote.alignment', 'quote.caption']];
        yield 'a separator' => [[['delimiter', ['style' => 'star']]], "***\n", ['delimiter.style']];
        yield 'tabs that indent a code' => [[$code("a\n \tb")], "```php\na\n \tb\n```\n", ['code.tabs']];
        yield 'colons that do not pair' => [[['note', ['title' => 'T', 'blocks' => self::blocks([$code(':::')], 'x')]]], "T\n\n```php\n:::\n```\n", ['code.colons']];
        yield 'colons that open only' => [[['wide', ['blocks' => self::blocks([$code(' ::: note')], 'x')]]], "```php\n ::: note\n```\n", ['code.colons']];
        yield 'colons that close first' => [[['wide', ['blocks' => self::blocks([$code(":::\n::: note")], 'x')]]], "```php\n:::\n::: note\n```\n", ['code.colons']];
        yield 'a note whose heading would be its title' => [[['note', ['title' => '', 'blocks' => self::blocks([['header', ['text' => 'A', 'level' => 2]]], 'x')]]], "::: note\n\n## A\n\n:::\n", ['note.title']];
        yield 'an alert of another kind' => [[['alert', ['type' => 'warning', 'align' => 'left', 'text' => 'a']]], "::: warning\n\na\n\n:::\n", ['alert']];
        yield 'an alert in the middle' => [[['alert', ['type' => 'info', 'align' => 'center', 'text' => 'a']]], "::: info\n\na\n\n:::\n", ['alert']];
        yield 'a table without headings' => [[['table', ['withHeadings' => false, 'stretched' => true, 'content' => [['a<br>b', 'c']]]]], "|  |  |\n| --- | --- |\n| a b | c |\n", ['inline.br', 'table.stretched', 'table.withoutHeadings']];
        yield 'a table with a caption' => [[['table', ['withHeadings' => true, 'caption' => '2. Prix', 'content' => [['a']]]]], "2\\. Prix\n\n| a |\n| --- |\n", ['table.caption']];
        yield 'a picture' => [[$image(['file' => ['url' => 'https://e.example/a.png', 'width' => 2], 'caption' => 'a <b>b</b>', 'withBorder' => true, 'stretched' => true, 'withBackground' => true])], "![](https://e.example/a.png \"a b\")\n", ['image.caption', 'image.file', 'image.stretched', 'image.withBackground', 'image.withBorder']];
        yield 'letters for numbers' => [[['list', ['style' => 'ordered', 'meta' => ['start' => 2, 'counterType' => 'lower-roman'], 'items' => [self::item('a')]]]], "2. a\n", ['list.counterType']];
        yield 'a list of six levels' => [[self::list('ordered', ['a' => ['b' => ['c' => ['d' => ['e' => ['f' => ['g']]]]]], 'h'])], "1. a\n   1. b\n      1. c\n         1. d\n            1. e\n            1. f\n            1. g\n2. h\n", ['list.depth']];
        yield 'notes of six levels' => [[self::notes(6)], "::: note T6\n\n::: note T5\n\n::: note T4\n\n::: note T3\n\n::: note T2\n\nT1\n\nfond\n\n:::\n\n:::\n\n:::\n\n:::\n\n:::\n", ['note']];
        yield 'containers of six levels' => [[self::containers(6)], str_repeat("::: {.un}\n\n", 5)."fond\n\n".trim(str_repeat(":::\n\n", 5))."\n", ['container']];
        yield 'a list under five notes' => [[['wide', ['blocks' => self::blocks([['wide', ['blocks' => self::blocks([['wide', ['blocks' => self::blocks([['wide', ['blocks' => self::blocks([self::list('unordered', ['a' => ['b']])], '4')]]], '3')]]], '2')]]], '1')]]], str_repeat("::: wide\n\n", 4)."- a\n- b\n\n".trim(str_repeat(":::\n\n", 4))."\n", ['list.depth']];
        yield 'a page' => [[['linkTool', ['link' => 'https://e.example/', 'meta' => ['title' => 'Un [titre]']]]], "[Un \\[titre\\]](https://e.example/)\n", ['linkTool']];
        yield 'a page with a blank title' => [[['linkTool', ['link' => 'https://e.example/', 'meta' => ['title' => ' ']]]], "[https\\://e.example/](https://e.example/)\n", ['linkTool']];
        yield 'a page without title' => [[['linkTool', ['link' => 'https://e.example/', 'meta' => []]]], "[https\\://e.example/](https://e.example/)\n", ['linkTool']];
        yield 'files' => [[['attaches', ['file' => ['url' => 'https://e.example/a.pdf', 'name' => 'a.pdf'], 'title' => '']], ['attaches', ['file' => ['url' => 'https://e.example/a.pdf', 'name' => 'a.pdf'], 'title' => 'Le guide']]], "[a.pdf](https://e.example/a.pdf)\n\n[Le guide](https://e.example/a.pdf)\n", ['attaches']];
        yield 'a button' => [[['button', ['text' => 'Aller', 'link' => 'https://e.example/']]], "[Aller](https://e.example/)\n", ['button']];
        yield 'an embed' => [[['embed', ['service' => 'youtube', 'source' => 'https://www.youtube.com/watch?v=abcdefghijk', 'embed' => 'https://www.youtube.com/embed/abcdefghijk', 'caption' => 'Une <b>vidéo</b>']]], "[Une vidéo](https://www.youtube.com/watch?v=abcdefghijk)\n", ['embed']];
        yield 'a film and a sound' => [[['video', ['sources' => [['url' => 'https://e.example/a.mp4'], ['url' => 'https://e.example/b.mp4']], 'title' => 'Film']], ['audio', ['sources' => [['url' => 'https://e.example/a.mp3']]]]], "[Film](https://e.example/a.mp4)\n\n[https\\://e.example/a.mp3](https://e.example/a.mp3)\n", ['audio', 'video']];
        yield 'a gallery' => [[['gallery', ['files' => [['url' => 'https://e.example/a.png', 'caption' => 'A'], ['url' => 'https://e.example/b.png']]]]], "![](https://e.example/a.png \"A\")\n\n![](https://e.example/b.png)\n", ['gallery']];
        yield 'a drawing and a formula' => [[['mermaid', ['code' => "graph TD\nA-->B"]], ['math', ['latex' => 'x^2']]], "```mermaid\ngraph TD\nA-->B\n```\n\n```latex\nx^2\n```\n", ['math', 'mermaid']];
        yield 'a fold' => [[['toggle', ['text' => 'Voir', 'blocks' => $inside('a')]], ['toggle', ['text' => '', 'blocks' => $inside('b')]]], "**Voir**\n\na\n\nb\n", ['toggle']];
        yield 'columns' => [[['columnFlow', ['blocks' => $inside('<b>a</b>')]], ['columns', ['cols' => [['blocks' => $inside('<b>b</b>')], ['blocks' => []], ['blocks' => $inside('c')]]]]], "**a**\n\n**b**\n\nc\n", ['columnFlow', 'columns']];
        yield 'a table of contents' => [[['toc', ['title' => 'Table', 'depth' => 3]], ['toc', ['title' => '', 'depth' => 2]]], "[TOC]\n\n[TOC]\n", ['toc']];
        yield 'a table of contents with a title' => [[['toc', ['title' => 'Table', 'depth' => 3]]], "[TOC]\n", ['toc']];
        yield 'a wide table of contents' => [[['toc', ['title' => '', 'depth' => 3, 'wide' => true]]], "[TOC]\n", ['toc']];
        yield 'a deep table of contents' => [[['toc', ['title' => '', 'depth' => 4]]], "[TOC]\n", ['toc']];
        yield 'a block without a form' => [[['credit', ['title' => '- Photos', 'text' => 'Ana &lt;x&gt; &amp;amp;<br>Bob']]], "\\- Photos — Ana \\<x\\> \\&amp;\\\nBob\n", ['credit']];
    }

    public function testAFootnoteReadsBackUnderItsNumber(): void
    {
        $written = new MarkdownWriter()->write($this->document([['paragraph', ['text' => 'Voir<sup data-footnote="n1">1</sup>.']], ['paragraph', ['text' => '<sup data-footnote="n1">1</sup>: a']], ['footnote', ['id' => 'n1', 'text' => '- note']]]));

        self::assertSame("Voir[^n1].\n\n[^n1]\\: a\n\n[^n1]: \\- note\n", $written->text);
        self::assertSame([], $written->simplified);

        $blocks = new MarkdownReader()->read($written->text)->document->blocks;

        self::assertSame(['paragraph', 'paragraph', 'footnote'], array_map(static fn (Block $block): string => $block->type, $blocks));
        self::assertSame(['id' => 'fn-1', 'text' => '- note'], $blocks[2]->data);
    }

    #[DataProvider('invisible')]
    public function testWhatShowsNothingIsLeftOut(string $html, string $markdown): void
    {
        $written = new MarkdownWriter()->write($this->document([['paragraph', ['text' => $html]]]));

        self::assertSame('' === $markdown ? '' : $markdown."\n", $written->text);
        self::assertSame([], $written->simplified);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invisible(): iterable
    {
        yield 'line breaks at the end' => ['a<br> <br>', 'a'];
        yield 'an empty mark' => ['a<b></b><i> </i>b', 'a b'];
        yield 'a line break in an empty mark' => ['a<b><br></b>b', "a\\\nb"];
        yield 'spaces inside a mark' => ['a<b> b </b>c', 'a **b** c'];
        yield 'line breaks inside a mark' => ['a<b><br>b<br></b>c', "a\\\n**b**\\\nc"];
        yield 'a no-break space inside a mark' => ["<b>Attention\u{a0}</b>: a", '**Attention**&#160;: a'];
        yield 'a no-break space before the text of a mark' => ["a<b>\u{a0}b</b>", 'a&#160;**b**'];
        yield 'several spaces' => ["a\n\t  b", 'a b'];
        yield 'an empty code' => ['a<code> </code>b', 'a b'];
        yield 'a link without text' => ['a<a href="https://e.example/"> </a>b', 'a b'];
        yield 'spaces inside a link' => ['a<a href="https://e.example/"> b </a>c', 'a [b](https://e.example/) c'];
        yield 'a line break inside a link' => ['a<a href="https://e.example/"><br>b </a>c', "a\\\n[b](https://e.example/) c"];
        yield 'a comment' => ['a<!-- x -->b', 'ab'];
        yield 'the same mark twice' => ['<b>a</b><strong>b</strong> <i>a</i><em>b</em> <s>a</s><s>b</s> <mark>a</mark><mark>b</mark> <code>a</code><code>b</code>', '**ab** _ab_ ~~ab~~ ==ab== `ab`'];
        yield 'three codes that touch' => ['<code>a</code><code>b</code><code>c</code>', '`abc`'];
        yield 'marks that touch between letters' => ['x<b>a</b><b><i>b</i></b> <b><i>a</i></b><b>b</b>', '&#120;**&#97;_b_** **_a_&#98;**'];
        yield 'marks that touch around others' => ['<b>a\\</b><b>b</b> <b>a</b><b><i>b</i></b> <b><i>a</i></b><b>b</b>', '**a\\\\b** **&#97;_b_** **_a_&#98;**'];
        yield 'a mark inside itself' => ['<b>a<strong>b</strong></b> <i>a<em>b</em></i> <s>a<s>b</s></s> <mark>a<mark>b</mark></mark>', '**ab** *ab* ~~ab~~ ==ab=='];
        yield 'an escaped sign before the same mark' => ['a_<b>b</b>', 'a\\_**b**'];
        yield 'spaces at the start of a line' => ['    a<br> - b<br>= <br>c', "a\\\n\\- b\\\n\\=\\\nc"];
        yield 'nothing' => ['', ''];
    }

    public function testAddressesAreReplaced(): void
    {
        $document = $this->document([
            ['paragraph', ['text' => '<a href="https://a.example/x">a</a>']],
            ['image', ['file' => ['url' => 'https://a.example/a.png'], 'caption' => '', 'withBorder' => false, 'withBackground' => false, 'stretched' => false]],
            ['button', ['text' => 'b', 'link' => 'https://a.example/b']],
        ]);

        self::assertSame(
            "[a](a.md?u=x&amp;y%20z)\n\n![](a.md?u=a.png&amp;y%20z)\n\n[b](a.md?u=b&amp;y%20z)\n",
            new MarkdownWriter()->write($document, static fn (string $url): string => 'a.md?u='.basename($url)."&y z\n")->text,
        );
        self::assertSame("[a](<%3C%3E%7C%5C()>)\n", new MarkdownWriter()->write($this->document([['paragraph', ['text' => '<a href="x">a</a>']]]), static fn (): string => "<>|\\()\t\r")->text);
        self::assertSame("[a](<>)\n", new MarkdownWriter()->write($this->document([['paragraph', ['text' => '<a href="x">a</a>']]]), static fn (): string => '')->text);
    }

    /**
     * The types an application adds, and data nobody checked.
     */
    public function testADocumentThatIsNotNormalizedGivesNoError(): void
    {
        $blocks = [];

        foreach (['paragraph', 'header', 'list', 'quote', 'warning', 'delimiter', 'code', 'table', 'image', 'alert', 'note', 'wide', 'definitionList', 'footnote', 'toc', 'linkTool', 'attaches', 'button', 'embed', 'video', 'gallery', 'mermaid', 'math', 'toggle', 'columnFlow', 'columns'] as $position => $type) {
            $blocks[] = new Block('b'.$position, $type, []);
        }

        self::assertSame(
            "## \n\n>\n\n::: warning\n\n:::\n\n***\n\n```\n\n```\n\n![](<>)\n\n::: info\n\n:::\n\n::: note\n\n:::\n\n::: wide\n\n:::\n\n[^]: \n\n[TOC]\n\n[](<>)\n\n[](<>)\n\n[](<>)\n\n[](<>)\n\n[](<>)\n\n```mermaid\n\n```\n",
            new MarkdownWriter()->write(new Document($blocks))->text,
        );
        self::assertSame([], new MarkdownWriter()->write(new Document([new Block('a', 'toc', [])]))->simplified);
    }

    /**
     * The inline elements an application adds to its profile.
     */
    public function testInlineElementsOfAnApplication(): void
    {
        $written = new MarkdownWriter()->write(new Document([new Block('a', 'paragraph', ['text' => 'a<i data-icon="star">x</i>b <a data-mention="ana" href="https://e.example/ana">@ana</a> <a data-ref="x" href="https://e.example/x">x</a> <strike>c</strike> <del>d</del>'])]));

        self::assertSame("ab [@ana](https://e.example/ana) [x](https://e.example/x) ~~c~~ ~~d~~\n", $written->text);
        self::assertSame(['inline.icon', 'inline.mention', 'inline.reference'], $written->simplified);
    }

    public function testRawHtmlIsShownAsCode(): void
    {
        $written = new MarkdownWriter()->write(new Document([new Block('a', 'raw', ['html' => "<p>a</p>\r\n<p>b</p>\r"])]));

        self::assertSame("```html\n<p>a</p>\n<p>b</p>\n\n```\n", $written->text);
        self::assertSame(['raw'], $written->simplified);
    }

    /**
     * In processor time, the two sizes read in turn: other processes of a loaded machine weigh on neither.
     */
    #[DataProvider('smallElements')]
    public function testAFieldOfSmallElementsTakesATimeInProportion(string $piece): void
    {
        $write = function (int $count) use ($piece): float {
            $writer = new InlineWriter(static fn (string $address): string => $address, new Simplifications());
            $start = $this->processorTime();
            $writer->line(str_repeat($piece, $count));

            return $this->processorTime() - $start;
        };
        [$small, $large] = [\INF, \INF];

        for ($reading = 0; $reading < 3; ++$reading) {
            $small = min($small, $write(1000));
            $large = min($large, $write(4000));
        }

        self::assertLessThan(8 * $small, $large);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function smallElements(): iterable
    {
        yield 'between letters' => ['<b>x</b>y'];
        yield 'between spaces' => ['<b>x</b> '];
    }

    /**
     * The next piece changes the end of a long text as it does that of a short one.
     */
    #[DataProvider('longTexts')]
    public function testALongTextIsWrittenAsAShortOne(string $long, string $end, string $markdown): void
    {
        $writer = new InlineWriter(static fn (string $address): string => $address, new Simplifications());

        self::assertSame($long.$markdown, $writer->line($long.$end));
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function longTexts(): iterable
    {
        foreach (['with spaces' => str_repeat('abcd ', 1000), 'without space' => str_repeat('abcd,', 1000), 'of characters of several bytes' => str_repeat('漢', 2000).','] as $name => $long) {
            yield $name.', a letter before a mark' => [$long, 'a<b>.b</b>', '&#97;**.b**'];
            yield $name.', an exclamation mark before a link' => [$long, '!<a href="u">b</a>', '\\![b](u)'];
            yield $name.', two codes' => [$long, '.<code>a</code><i></i><code>b</code>', '.`a` `b`'];
        }

        // One byte more or less puts the cut on the other half of a character, or of an escaped backslash.
        foreach (['', 'x'] as $start) {
            yield ('' === $start ? 'even' : 'odd').' characters of two bytes, a letter before a mark' => [$start.str_repeat('é', 3000), 'a<b>.b</b>', '&#97;**.b**'];
            yield ('' === $start ? 'even' : 'odd').' characters of two bytes, after a space' => [$start.str_repeat('é', 1200).' '.str_repeat('é', 300), 'a<b>.b</b>', '&#97;**.b**'];
            yield ('' === $start ? 'even' : 'odd').' few characters of two bytes' => [$start.str_repeat('é', 1250), 'a<b>.b</b>', '&#97;**.b**'];
        }
    }

    public function testAnAddressCutByAnElementAfterAWordAndAComma(): void
    {
        $writer = new InlineWriter(static fn (string $address): string => $address, new Simplifications());

        self::assertSame('un,ht&#116;p://a.example', $writer->line('un,ht<b></b>tp://a.example'));
    }

    public function testManyBackslashesStayEscaped(): void
    {
        $writer = new InlineWriter(static fn (string $address): string => $address, new Simplifications());

        foreach (['', 'x', 'xy'] as $start) {
            $text = $start.str_repeat('\\', 3000);
            $markdown = $start.str_repeat('\\', 6000);

            self::assertSame($markdown.'\\``b`', $writer->line($text.'`<code>b</code>'));
            self::assertSame($markdown.'**b**', $writer->line($text.'<b>b</b>'));
            self::assertSame('_'.$markdown.'b_', $writer->line('<i>'.$text.'</i><i>b</i>'));
        }
    }

    /**
     * Texts nobody wrote, of the signs that mean something to Markdown, inside elements that touch: what is read back
     * shows the same characters, under the same marks.
     */
    #[DataProvider('seeds')]
    public function testAnyTextReadsBack(int $seed): void
    {
        $random = new Randomizer(new Xoshiro256StarStar($seed));
        $ujo = new Ujo();

        for ($turn = 0; $turn < 60; ++$turn) {
            $html = self::anyHtml($random, 0);
            $document = $ujo->normalize(Document::fromArray(['blocks' => [Samples::paragraph($html), Samples::paragraph('fin', 'p1')]]));
            $written = new MarkdownWriter()->write($document);

            if ([] !== $written->simplified) {
                continue;
            }

            $read = new MarkdownReader()->read("\n".$written->text)->document->blocks;
            $texts = array_map(static fn (Block $block): string => InlineText::of($block->data['text'] ?? null), $read);
            $expected = InlineText::of($document->blocks[0]->data['text'] ?? null);

            self::assertSame('' === $expected ? ['fin'] : [$expected, 'fin'], '' === $expected ? \array_slice($texts, -1) : $texts, $html."\n".$written->text);
        }
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function seeds(): iterable
    {
        for ($seed = 1; $seed <= 10; ++$seed) {
            yield 'seed '.$seed => [$seed];
        }
    }

    private static function anyHtml(Randomizer $random, int $depth): string
    {
        $signs = ['a', 'é', 'B2', ' ', '.', '!', '*', '**', '_', '~~', '=', '==', '`', '``', '[', ']', '(', ')', '\\', '#', '- ', '+ ', '1. ', '&amp;', '&lt;', '&gt;', '&amp;amp;', '|', ':', ':::', '{', '}', '"', 'https://e.example/x', 'www.e.example', 'a@b.example', '[^1]', '---', '<br>', '&nbsp;', '漢', '&#8203;', "\n"];
        $html = '';

        for ($piece = $random->getInt(1, 5); $piece > 0; --$piece) {
            $tag = $depth < 3 && 0 === $random->getInt(0, 3) ? ['b', 'i', 's', 'mark', 'code'][$random->getInt(0, 4)] : '';
            $html .= match ($tag) {
                '' => $signs[$random->getInt(0, \count($signs) - 1)],
                'code' => '<code>'.str_replace('<br>', '', self::anyHtml($random, 3)).'</code>',
                default => '<'.$tag.'>'.self::anyHtml($random, $depth + 1).'</'.$tag.'>',
            };
        }

        return $html;
    }

    /**
     * @param list<array{0: string, 1: Data, 2?: Data}> $blocks
     */
    private function document(array $blocks): Document
    {
        return new Ujo()->normalize(Document::fromArray(['blocks' => self::blocks($blocks, 'b')]));
    }

    /**
     * @param list<array{0: string, 1: Data, 2?: Data}> $blocks
     *
     * @return list<array<string, mixed>>
     */
    private static function blocks(array $blocks, string $prefix): array
    {
        $documents = [];

        foreach ($blocks as $position => $block) {
            $documents[] = ['id' => $prefix.'-'.$position, 'type' => $block[0], 'data' => $block[1]] + (isset($block[2]) ? ['tunes' => $block[2]] : []);
        }

        return $documents;
    }

    /**
     * @param array<int|string, mixed> $items a text, or a text and the items under it
     * @param Data                     $meta
     *
     * @return array{string, Data}
     */
    private static function list(string $style, array $items, array $meta = []): array
    {
        return ['list', ['style' => $style, 'meta' => $meta, 'items' => self::items($items)]];
    }

    /**
     * @param array<int|string, mixed> $items
     *
     * @return list<Data>
     */
    private static function items(array $items): array
    {
        $list = [];

        foreach ($items as $text => $item) {
            $list[] = ['content' => \is_array($item) ? $text : $item, 'meta' => [], 'items' => \is_array($item) ? self::items($item) : []];
        }

        return $list;
    }

    /**
     * @param array{0: string, 1: Data, 2?: Data} ...$blocks
     *
     * @return array{string, Data}
     */
    private static function box(string $type, string $title, array ...$blocks): array
    {
        return [$type, ['title' => $title, 'blocks' => self::blocks(array_values($blocks), 'in'.$title)]];
    }

    /**
     * @return array{string, Data}
     */
    private static function notes(int $levels): array
    {
        return self::box('note', 'T'.$levels, 1 === $levels ? ['paragraph', ['text' => 'fond']] : self::notes($levels - 1));
    }

    /**
     * @return Data
     */
    private static function item(string $content, ?bool $checked = null): array
    {
        return ['content' => $content, 'meta' => null === $checked ? [] : ['checked' => $checked], 'items' => []];
    }

    /**
     * The document as a reader sees it: without the identifiers of its blocks, and with one element for each mark.
     */
    private function seen(Document $document): string
    {
        $json = json_encode($document->toArray()['blocks'], \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE | \JSON_PRETTY_PRINT);

        return preg_replace(['/^ *"id": .*\n/m', '~(</?)b>~', '~(</?)i>~', '/&quot;|&#039;/'], ['', '$1strong>', '$1em>', "'"], $json) ?? '';
    }

    /**
     * @param array<array-key, mixed> $data
     * @param list<string>            $simplified
     */
    #[DataProvider('unchecked')]
    public function testDataNobodyChecked(string $type, array $data, string $markdown, array $simplified = []): void
    {
        $written = new MarkdownWriter()->write(new Document([new Block('a', $type, $data)]));

        self::assertSame($markdown."\n", $written->text);
        self::assertSame($simplified, $written->simplified);
    }

    /**
     * @return iterable<string, array{0: string, 1: array<array-key, mixed>, 2: string, 3?: list<string>}>
     */
    public static function unchecked(): iterable
    {
        $items = ['x', ['content' => 'a'], 'y', ['content' => 'b', 'items' => [1, ['content' => 'c']]]];

        yield 'a comment' => ['paragraph', ['text' => 'a<!-- x -->b'], 'ab'];
        yield 'a level under one' => ['header', ['level' => 0, 'text' => 'a'], '# a'];
        yield 'a level over six' => ['header', ['level' => 7, 'text' => 'a'], '###### a'];
        yield 'a level that is no number' => ['header', ['level' => 'x', 'text' => 'a'], '## a'];
        yield 'items that are no items' => ['list', ['style' => 'ordered', 'items' => $items], "1. a\n2. b\n   1. c"];
        yield 'a number under zero' => ['list', ['style' => 'ordered', 'meta' => ['start' => -1], 'items' => [['content' => 'a']]], '1. a'];
        yield 'a number of ten digits' => ['list', ['style' => 'ordered', 'meta' => ['start' => 1_000_000_000], 'items' => [['content' => 'a']]], '1. a'];
        yield 'a number as a text' => ['list', ['style' => 'ordered', 'meta' => ['start' => '5'], 'items' => [['content' => 'a']]], '1. a'];
        yield 'a box nobody checked' => ['list', ['style' => 'checklist', 'items' => [['content' => 'a']]], '- [ ] a'];
        yield 'classes that are no text' => ['container', ['classes' => [1, 'a'], 'blocks' => []], "::: {.a}\n\n:::"];
        yield 'rows that are no rows' => ['table', ['content' => ['x', ['a']]], "|  |\n| --- |\n| a |", ['table.withoutHeadings']];
        yield 'rows of several widths' => ['table', ['withHeadings' => true, 'content' => [['a'], ['b', 'c']]], "| a |  |\n| --- | --- |\n| b | c |"];
        yield 'sources that are no sources' => ['video', ['sources' => ['x', ['url' => 'https://e.example/a.mp4']]], '[https\\://e.example/a.mp4](https://e.example/a.mp4)', ['video']];
        yield 'the name of a footnote with a space' => ['paragraph', ['text' => '<sup data-footnote="a b">1</sup>'], '1', ['inline.sup']];
        yield 'the name of a footnote with a line feed' => ['paragraph', ['text' => "<sup data-footnote=\"a\n\">1</sup>"], '1', ['inline.sup']];
    }

    /**
     * The text of a type an application adds, on lines of its own.
     */
    public function testTheTextOfAnApplication(): void
    {
        $writer = new MarkdownWriter(new PlainText()->with('autre', static fn (): string => "\n - a\n\n\n\nb \n"));

        self::assertSame("\\- a\n\nb\n", $writer->write(new Document([new Block('a', 'autre', [])]))->text);
    }

    /**
     * @return array{string, Data}
     */
    private static function containers(int $levels): array
    {
        return ['container', ['classes' => ['un'], 'blocks' => self::blocks([1 === $levels ? ['paragraph', ['text' => 'fond']] : self::containers($levels - 1)], 'c'.$levels)]];
    }

    private function processorTime(): float
    {
        /** @var array<string, int> $usage */
        $usage = getrusage();

        return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1_000_000;
    }
}
