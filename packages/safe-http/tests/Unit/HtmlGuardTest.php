<?php

declare(strict_types=1);

namespace Phil\SafeHttp\Tests\Unit;

use Dom\HTMLDocument;
use Phil\SafeHttp\HtmlGuard;
use Phil\SafeHttp\TreeCost;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(HtmlGuard::class)]
#[CoversClass(TreeCost::class)]
final class HtmlGuardTest extends TestCase
{
    /**
     * @return iterable<string, array{string}>
     */
    public static function hostilePages(): iterable
    {
        $formats = implode('', array_map(static fn (int $number): string => '<b a='.$number.'>', range(1, 250)));

        yield 'formatting elements opened again in each paragraph, 9 KiB' => ['<p>'.$formats.str_repeat('<p>x', 1700)];
        yield 'the same without a first paragraph' => [$formats.str_repeat('<p>x', 1700)];
        yield 'the same after ends hidden in a comment' => ['<p>'.$formats.'<!--'.str_repeat('</b>', 250).'-->'.str_repeat('<p>x', 1700)];
        yield 'the same after ends the parser ignores in a cell' => ['<p>'.$formats.'<table><td>'.str_repeat('</b>', 250).str_repeat('<p>x', 1700)];
        yield 'one formatting element of 8 KiB' => ['<b a="'.str_repeat('a', 8192).'">'.str_repeat('<p>x', 9000)];
        yield 'nested elements' => [str_repeat('<div>', 50_000)];
        yield 'nested elements whose end tags are ignored' => [str_repeat('<p><div></p>', 50_000)];
        yield 'nested list items' => [str_repeat('<li><dd>', 25_000)];
        yield 'attributes in one tag' => ['<p '.implode(' ', array_map(static fn (int $number): string => 'a'.$number, range(1, 50_000))).'>'];
        yield 'attributes merged into the body' => [implode('', array_map(static fn (int $number): string => '<body a'.$number.'>', range(1, 40_000)))];
        yield 'elements without end, 1 MiB' => [str_repeat('<br>x', 200_000)];
        yield 'comments' => [str_repeat('<!>', 300_000)];
    }

    #[DataProvider('hostilePages')]
    public function testAPageWhoseTreeWouldCostTooMuchIsRefused(string $html): void
    {
        self::assertFalse(HtmlGuard::accepts($html));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function ordinaryPages(): iterable
    {
        yield 'nothing' => [''];
        yield 'text' => ['Some text, 1 < 2'];
        yield 'an article of a thousand paragraphs' => ['<!DOCTYPE html><html lang="en"><head><title>A < b</title></head><body>'.str_repeat('<div class="a"><p>Text <b>bold</b> and <a href="/a?b=c">link</a><br>line</p><hr></div>', 1000).'</body></html>'];
        yield 'a long list without its optional end tags' => ['<ul>'.str_repeat('<li><p>text', 5_000).'</ul>'];
        yield 'lists without their optional end tags' => [str_repeat('<div><ul><li>one<li>two</ul><dl><dt>a<dd>b<dt>c<dd>d</dl></div>', 1000)];
        yield 'a table without its optional end tags' => ['<table>'.str_repeat('<tr><th>a<td>b', 4_000).'</table>'];
        yield 'a script that writes elements' => ['<script>'.str_repeat('document.write("<b a=1><p><div>");', 20_000).'</script>'];
        yield 'drawings with a title and a style' => [str_repeat('<svg><title>A</title><style>a > b {}</style><g><path d="M0 0"/><path d="M1 1"/></g></svg>', 1000)];
        yield 'a page of icons' => [str_repeat('<p><svg viewBox="0 0 9 9"><desc>Made here.</desc><g><path d="M0 0"/><circle r="1" /></g><path d="M1 1"/></svg> text</p>', 1500)];
        yield 'one formatting element never closed' => ['<font color="red">'.str_repeat('<p>text</p>', 10_000)];
    }

    #[DataProvider('ordinaryPages')]
    public function testAnOrdinaryPageIsAccepted(string $html): void
    {
        self::assertTrue(HtmlGuard::accepts($html));
    }

    #[TestWith(["<p>\0</p>"])]
    #[TestWith(["\x1B\$B<p>"])]
    #[TestWith(['<svg><![CDATA[<b>]]></svg>'])]
    #[TestWith(['<![CDATA[<b>'])]
    #[TestWith(['<svg><title><b></title></svg>'])]
    #[TestWith(['<math><style><b></style></math>'])]
    #[TestWith(['<select><title><b></title></select>'])]
    #[TestWith(['<frameset><title><b></title></frameset>'])]
    #[TestWith(['<svg><title>a<b'])]
    public function testAPageWhoseTagsAreUncertainIsRefused(string $html): void
    {
        self::assertFalse(HtmlGuard::accepts($html));
    }

    #[TestWith(['<svg><![CDATA[a > b]]><b></b></svg>'])]
    #[TestWith(['<svg><title>a</title></svg><title><b></title>'])]
    #[TestWith(['<svg><title></title><g></g></svg>'])]
    #[TestWith(['<select><option>a</select><title><b></title>'])]
    public function testAPageWhoseTagsAreCertainIsAccepted(string $html): void
    {
        self::assertTrue(HtmlGuard::accepts($html));
    }

    public function testAPageIsAcceptedUpToItsBudget(): void
    {
        self::assertTrue(HtmlGuard::accepts('a', 481));
        self::assertFalse(HtmlGuard::accepts('a', 480));
    }

    /**
     * @param positive-int $memory
     */
    #[TestWith(['<br a="', 0])]
    #[TestWith(['<br a=', 0])]
    #[TestWith(['<br', 0])]
    #[TestWith(['<br a', 0])]
    #[TestWith(['<!--', 604])]
    #[TestWith(['<!', 602])]
    public function testAPageCutInATagIsReadToItsEnd(string $html, int $memory): void
    {
        self::assertTrue(HtmlGuard::accepts($html, max(\strlen($html), $memory)));
    }

    /**
     * An accepted page is read within the memory it was given, and a refused one is close to the budget.
     */
    public function testTheTreeOfAnAcceptedPageHoldsInItsBudget(): void
    {
        $html = '<p>'.implode('', array_map(static fn (int $number): string => '<b a='.$number.'>', range(1, 250))).str_repeat('<p>x', 280);
        self::assertTrue(HtmlGuard::accepts($html));

        $before = memory_get_usage();
        memory_reset_peak_usage();
        $document = HTMLDocument::createFromString($html, \LIBXML_NOERROR, 'UTF-8');

        self::assertGreaterThan(70_000, $document->getElementsByTagName('b')->length);
        self::assertLessThan(HtmlGuard::MAX_MEMORY, memory_get_peak_usage() - $before);
    }

    /**
     * The greatest number of times each piece holds in a page, after a beginning that makes its cost show: within a
     * small budget of memory, then within a small budget of steps.
     *
     * @return iterable<string, array{string, string, int<1, max>, 3?: bool}>
     */
    public static function bounds(): iterable
    {
        yield 'elements' => ['', '<br>', 431];
        yield 'texts' => ['', 'x<br>', 240];
        yield 'attributes' => ['', '<br a>', 278];
        yield 'attributes with values' => ['', '<br a=1 b = "2>" c=\'3>\' d>', 132];
        yield 'attributes after slashes' => ['', '<br/a/b/ >', 204];
        yield 'an equals sign as a name' => ['', '<br =a =>', 276];
        yield 'comments' => ['', '<!-- <br> -->', 427];
        yield 'short comments' => ['', '<!--><!--->', 216];
        yield 'comments ended by a bang' => ['', '<!-- <br> --!>', 426];
        yield 'declarations' => ['', '<!a <br><?b <br></ c>', 143];
        yield 'a less-than sign alone' => ['', '<1', 242];
        yield 'ends of paragraphs' => ['', '</p>', 434];
        yield 'ends of paragraphs opened' => ['', '<p></p>', 429];
        yield 'ends of line breaks' => ['', '</br>', 433];
        yield 'tables' => ['', '<table></table>', 143];
        yield 'columns' => ['', '<col>', 216];
        yield 'text elements' => ['', '<title><b><b></title>', 236];
        yield 'scripts' => ['', '<script><b></script>', 236];
        yield 'a script in a comment of a script' => ['', '<script><!--<script></script><b>--></script>', 231];
        yield 'a script after a comment' => ['', '<script><!-- --><b></SCRIPT>', 234];
        yield 'a script closed in its comment' => ['', '<script><!--<b></script>', 235];
        yield 'a script whose comment closes at once' => ['', '<script><!--><script></script>', 234];
        yield 'a script in a script in a comment' => ['', '<script><!--<script></script><script></script></script>', 229];
        yield 'an open element' => ['<x-a>', '<x-a>', 428];
        yield 'steps of tags' => [str_repeat('<x-a>', 200), '<x-b></x-b>', 227];
        yield 'headings' => ['', '<h1></h2>', 427];
        yield 'headings opened in others' => ['', '<h1><h2></h1>', 214];
        yield 'attributes of the body' => ['', '<body a b c d e f g h i j>', 66];
        yield 'attributes of the page' => ['', '<html a b c d e f g h i j><body a b c d e f g h i j>', 33];
        yield 'blocks' => ['<b a="'.str_repeat('a', 2000).'">', '<div>', 72];
        yield 'ends of blocks' => ['<b a="'.str_repeat('a', 2000).'">', '</div>', 87];
        yield 'inline elements' => ['<b a="'.str_repeat('a', 2000).'">', '<i>', 424];
        yield 'inline elements closed' => ['<b a="'.str_repeat('a', 2000).'">', '<i></i>', 421];
        yield 'nobr' => ['<b a="'.str_repeat('a', 2000).'">', '<nobr>', 24];
        yield 'links closed by others' => ['<b a="'.str_repeat('a', 2000).'">', '<a>', 419];
        yield 'links in a drawing' => ['<b a="'.str_repeat('a', 2000).'"><svg>', '<a>', 24];
        yield 'links' => ['', '<a>', 432];
        yield 'links in a cell' => ['', '<table><td><a>', 12];
        yield 'ends of missing formatting elements' => ['<b a="'.str_repeat('a', 2000).'">', '</i>', 87];
        yield 'formatting elements closed out of order' => ['<b a="'.str_repeat('a', 2000).'">', '<i><u></i></u>', 47];
        yield 'formatting elements closed around a block' => ['<b a="'.str_repeat('a', 2000).'">', '<i><p></i></p>', 17];
        yield 'formatting elements closed around eight blocks' => ['<b a="'.str_repeat('a', 2000).'">', '<i><dd><li><dd><li><dd><li><dd><li></i>', 3];
        yield 'formatting elements closed around seven blocks' => ['<b a="'.str_repeat('a', 2000).'">', '<i><dd><li><dd><li><dd><li><dd></i>', 4];
        yield 'formatting elements closed around nine blocks' => ['<b a="'.str_repeat('a', 2000).'">', '<i><dd><li><dd><li><dd><li><dd><li><dd></i>', 3];
        yield 'formatting elements closed in a cell' => ['', '<i><table><td></i></td></table>', 9];
        yield 'formatting elements closed in a button' => ['', '<i><button></i></button>', 13];
        yield 'formatting elements left in a block' => ['', '<div><i></div>', 19];
        yield 'paragraphs' => ['', '<p>', 432];
        yield 'a block in a paragraph' => ['', '<p><div></div>', 214];
        yield 'a form in a paragraph' => ['', '<p><form></form>', 213];
        yield 'a paragraph in a drawing' => ['', '<svg><p><div></svg>', 143];
        yield 'items' => ['', '<li>', 431];
        yield 'items in a drawing' => ['', '<svg><td>', 215];
        yield 'terms' => ['', '<dt><dd>', 215];
        yield 'rows' => ['', '<table><tr><td><tr><th></table>', 61];
        yield 'cells' => ['', '<td><th>', 215];
        yield 'items closed' => ['', '<ul><li></li></ul>', 213];
        yield 'items closed in another list' => ['', '<li><ul></li>', 214];
        yield 'items closed in another ordered list' => ['', '<li><ol></li>', 214];
        yield 'items closed in a cell' => ['', '<li><td></li>', 214];
        yield 'items closed in a button' => ['', '<li><button></li>', 213];
        yield 'lists' => ['', '<ul><li></ul>', 214];
        yield 'ordered lists' => ['', '<ol><li></ol>', 214];
        yield 'definition lists' => ['', '<dl><dt><dd></dl>', 143];
        yield 'sections with an open element' => ['', '<div><x-a></div>', 213];
        yield 'a block an item closes' => ['', '<li><div><li><x-a></div>', 107];
        yield 'a block a term closes' => ['', '<dt><div><dt><x-a></div>', 107];
        yield 'a block a definition closes' => ['', '<dd><div><dd><x-a></div>', 107];
        yield 'a block a button closes' => ['', '<button><div><button></button><x-a></div>', 106];
        yield 'a block a heading may close' => ['', '<h1><div><h1><x-a></div>', 107];
        yield 'a block an end tag may close' => ['', '<x-a><div><x-b><x-c></x-b></div>', 106];
        yield 'a block a cell closes' => ['', '<div><td></td><x-a></div>', 142];
        yield 'a block with an ignored end' => ['', '<x-b><div><x-a></x-b></div>', 142];
        yield 'a paragraph closed around an element' => ['', '<p><x-a></p>', 144];
        yield 'blocks in a drawing' => ['', '<svg><main><x-a></main></svg>', 142];
        yield 'blocks in a formula' => ['', '<math><main><x-a></main></math>', 141];
        yield 'cells closed by their table' => ['', '<table><td></table>', 107];
        yield 'rows closed around their cell' => ['', '<table><tr><td></tr></td></table>', 86];
        yield 'tables closed in a button' => ['', '<table><button></table>', 107];
        yield 'blocks closed in a cell' => ['', '<div><td></div></td>', 213];
        yield 'blocks closed in a button' => ['', '<div><button></div></button>', 211];
        yield 'forms' => ['', '<form><div></form></div>', 212];
        yield 'forms closed in a cell' => ['', '<form><td></form></td>', 212];
        yield 'forms closed in a button' => ['', '<form><button></form></button>', 210];
        yield 'frames' => ['', '<frameset></frameset>', 415];
        yield 'unknown elements closed around a block' => ['', '<x-a><div></x-a></div>', 212];
        yield 'unknown elements closed around another' => ['', '<x-a><x-b></x-a></x-b>', 212];
        yield 'integration points outside a drawing' => ['', '<desc><div></desc></div>', 212];
        yield 'integration points' => ['', '<svg><desc></desc></svg>', 212];
        yield 'images in a drawing' => ['', '<svg><image></svg>', 213];
        yield 'drawings' => ['', '<svg></svg>', 425];
        yield 'a formatting element in two blocks' => ['', '<div><i></div><div></i></div>', 61];
        yield 'formatting elements in blocks' => ['', '<div><i><u></div></u></i>', 86];
        yield 'closed drawings' => ['', '<svg><path/><x-a></svg>', 142];
        yield 'empty shapes' => ['<b a="'.str_repeat('a', 2000).'"><svg>', '<path d/>', 65];
        yield 'empty shapes with a space' => ['', '<svg><path d="M0" / ><path d=a/></svg><div>', 83];
        yield 'empty drawings' => [str_repeat('<x-a>', 200), '<svg/><math/>', 114];
        yield 'empty elements outside a drawing' => ['', '<x-a/><x-b />', 213];
        yield 'empty links in a drawing' => ['', '<svg><a/></svg>', 16];
        yield 'empty elements that leave a drawing' => ['', '<svg><b/></svg>', 19];
        yield 'shapes after an element that leaves a drawing' => ['', '<svg><p></p><path/></svg>', 142];
        yield 'shapes after a line break in a drawing' => ['', '<svg><br><path/></svg>', 142];
        yield 'shapes after an end that leaves a drawing' => ['', '<div><svg></div><path/></svg>', 142];
        yield 'shapes after the end of a paragraph' => ['', '<svg></p><path/></svg>', 142];
        yield 'shapes after the end of a line break' => ['', '<svg></br><path/></svg>', 142];
        yield 'shapes after a formatting end' => ['', '<i><svg></i><path/></svg>', 86];
        yield 'shapes after a formatting end in a drawing' => ['', '<svg><a></a><path/></svg>', 142];
        yield 'shapes in an integration point' => ['', '<svg><desc><path/></desc></svg>', 141];
        yield 'shapes in a list of choices' => ['', '<select><svg><path/></svg></select>', 141];
        yield 'shapes in frames' => ['<frameset>', '<svg><path/></svg>', 212];
        yield 'integration points around a formatting element' => ['', '<p><b></p><svg><desc></desc></svg></b>', 9];
        yield 'integration points around an element' => ['', '<svg><desc><x-a></desc></x-a></svg>', 141];
        yield 'shapes in a formula' => ['', '<math><path/></math>', 212];
        yield 'comments closed at once' => ['', '<!---->', 431];
        yield 'comments that a dash and a bang do not end' => ['', '<!---!><br>-->', 426];
        yield 'empty values' => ['', '<br a="">', 276];
        yield 'a script closed by capitals in its comment' => ['', '<script><!--<b></SCRIPT>', 235];
        yield 'shapes whose value ends by a slash' => ['<svg>', '<path d=a/>', 274];
        yield 'shapes left open' => ['<svg>', '<path d="M0" >', 273];
        yield 'empty shapes without attribute' => ['<svg>', '<path />', 424];
        yield 'empty paragraphs in a drawing' => ['', '<svg><p/></svg>', 214];
        yield 'unknown elements closed around a row' => ['', '<table><x-a><tr></x-a></table>', 86];
        yield 'unknown elements closed around a choice' => ['', '<x-a><option></x-a>', 212];
        yield 'elements whose name ends like a heading' => ['', '<x-h1></x-h2>', 423];
        yield 'elements whose name starts like a heading' => ['', '<h1-a></h2-a>', 423];
        yield 'shapes after a missing end' => ['', '<svg></x-a><path/></svg>', 212];
        yield 'items in the list of an item' => ['', '<li><ul><li><x-a></ul></li>', 107];
        yield 'items in the ordered list of an item' => ['', '<li><ol><li><x-a></ol></li>', 107];
        yield 'terms in the list of a definition' => ['', '<dd><dl><dt><x-a></dl></dd>', 107];
        yield 'an item in a block' => ['', '<div><li></div>', 214];
        yield 'a term in a block' => ['', '<div><dt></div>', 214];
        yield 'a row in a block' => ['', '<div><tr><x-a></div>', 142];
        yield 'cells closed around a block' => ['', '<td><div></td></div>', 213];
        yield 'ends of missing formatting elements in a block' => ['<b a="'.str_repeat('a', 2000).'"><div>', '</i>', 86];
        yield 'formatting elements closed around many blocks' => ['', '<i><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div></i>', 4];
        yield 'elements, in steps' => ['', '<br>', 5_000, true];
        yield 'texts, in steps' => ['', 'x<br>', 5_000, true];
        yield 'attributes, in steps' => ['', '<br a>', 5_000, true];
        yield 'attributes with values, in steps' => ['', '<br a=1 b = "2>" c=\'3>\' d>', 714, true];
        yield 'attributes after slashes, in steps' => ['', '<br/a/b/ >', 2_500, true];
        yield 'an equals sign as a name, in steps' => ['', '<br =a =>', 5_000, true];
        yield 'ends of paragraphs, in steps' => ['', '</p>', 5_000, true];
        yield 'ends of paragraphs opened, in steps' => ['', '<p></p>', 1_666, true];
        yield 'ends of line breaks, in steps' => ['', '</br>', 5_000, true];
        yield 'tables, in steps' => ['', '<table></table>', 1_666, true];
        yield 'columns, in steps' => ['', '<col>', 5_000, true];
        yield 'text elements, in steps' => ['', '<title><b><b></title>', 1_666, true];
        yield 'scripts, in steps' => ['', '<script><b></script>', 1_666, true];
        yield 'a script in a comment of a script, in steps' => ['', '<script><!--<script></script><b>--></script>', 1_666, true];
        yield 'a script after a comment, in steps' => ['', '<script><!-- --><b></SCRIPT>', 1_666, true];
        yield 'a script closed in its comment, in steps' => ['', '<script><!--<b></script>', 1_666, true];
        yield 'a script whose comment closes at once, in steps' => ['', '<script><!--><script></script>', 1_666, true];
        yield 'a script in a script in a comment, in steps' => ['', '<script><!--<script></script><script></script></script>', 1_666, true];
        yield 'an open element, in steps' => ['<x-a>', '<x-a>', 98, true];
        yield 'headings, in steps' => ['', '<h1></h2>', 1_666, true];
        yield 'headings opened in others, in steps' => ['', '<h1><h2></h1>', 56, true];
        yield 'attributes of the body, in steps' => ['', '<body a b c d e f g h i j>', 10, true];
        yield 'attributes of the page, in steps' => ['', '<html a b c d e f g h i j><body a b c d e f g h i j>', 5, true];
        yield 'blocks, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<div>', 97, true];
        yield 'ends of blocks, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '</div>', 1_666, true];
        yield 'inline elements, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<i>', 69, true];
        yield 'inline elements closed, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<i></i>', 624, true];
        yield 'nobr, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<nobr>', 69, true];
        yield 'links closed by others, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<a>', 1_000, true];
        yield 'links in a drawing, in steps' => ['<b a="'.str_repeat('a', 2000).'"><svg>', '<a>', 69, true];
        yield 'links, in steps' => ['', '<a>', 1_667, true];
        yield 'links in a cell, in steps' => ['', '<table><td><a>', 28, true];
        yield 'ends of missing formatting elements, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '</i>', 1_666, true];
        yield 'formatting elements closed out of order, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<i><u></i></u>', 249, true];
        yield 'formatting elements closed around a block, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<i><p></i></p>', 277, true];
        yield 'formatting elements closed around eight blocks, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<i><dd><li><dd><li><dd><li><dd><li></i>', 9, true];
        yield 'formatting elements closed around seven blocks, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<i><dd><li><dd><li><dd><li><dd></i>', 11, true];
        yield 'formatting elements closed around nine blocks, in steps' => ['<b a="'.str_repeat('a', 2000).'">', '<i><dd><li><dd><li><dd><li><dd><li><dd></i>', 8, true];
        yield 'formatting elements closed in a cell, in steps' => ['', '<i><table><td></i></td></table>', 27, true];
        yield 'formatting elements closed in a button, in steps' => ['', '<i><button></i></button>', 34, true];
        yield 'formatting elements left in a block, in steps' => ['', '<div><i></div>', 40, true];
        yield 'paragraphs, in steps' => ['', '<p>', 2_500, true];
        yield 'a block in a paragraph, in steps' => ['', '<p><div></div>', 1_000, true];
        yield 'a form in a paragraph, in steps' => ['', '<p><form></form>', 714, true];
        yield 'a paragraph in a drawing, in steps' => ['', '<svg><p><div></svg>', 28, true];
        yield 'items, in steps' => ['', '<li>', 2_500, true];
        yield 'items in a drawing, in steps' => ['', '<svg><td>', 49, true];
        yield 'terms, in steps' => ['', '<dt><dd>', 1_250, true];
        yield 'rows, in steps' => ['', '<table><tr><td><tr><th></table>', 27, true];
        yield 'cells, in steps' => ['', '<td><th>', 1_250, true];
        yield 'items closed, in steps' => ['', '<ul><li></li></ul>', 625, true];
        yield 'items closed in another list, in steps' => ['', '<li><ul></li>', 40, true];
        yield 'items closed in another ordered list, in steps' => ['', '<li><ol></li>', 40, true];
        yield 'items closed in a cell, in steps' => ['', '<li><td></li>', 40, true];
        yield 'items closed in a button, in steps' => ['', '<li><button></li>', 40, true];
        yield 'lists, in steps' => ['', '<ul><li></ul>', 833, true];
        yield 'ordered lists, in steps' => ['', '<ol><li></ol>', 833, true];
        yield 'definition lists, in steps' => ['', '<dl><dt><dd></dl>', 555, true];
        yield 'sections with an open element, in steps' => ['', '<div><x-a></div>', 833, true];
        yield 'a block an item closes, in steps' => ['', '<li><div><li><x-a></div>', 25, true];
        yield 'a block a term closes, in steps' => ['', '<dt><div><dt><x-a></div>', 25, true];
        yield 'a block a definition closes, in steps' => ['', '<dd><div><dd><x-a></div>', 25, true];
        yield 'a block a button closes, in steps' => ['', '<button><div><button></button><x-a></div>', 27, true];
        yield 'a block a heading may close, in steps' => ['', '<h1><div><h1><x-a></div>', 25, true];
        yield 'a block an end tag may close, in steps' => ['', '<x-a><div><x-b><x-c></x-b></div>', 27, true];
        yield 'a block a cell closes, in steps' => ['', '<div><td></td><x-a></div>', 43, true];
        yield 'a block with an ignored end, in steps' => ['', '<x-b><div><x-a></x-b></div>', 30, true];
        yield 'a paragraph closed around an element, in steps' => ['', '<p><x-a></p>', 56, true];
        yield 'blocks in a drawing, in steps' => ['', '<svg><main><x-a></main></svg>', 384, true];
        yield 'blocks in a formula, in steps' => ['', '<math><main><x-a></main></math>', 42, true];
        yield 'cells closed by their table, in steps' => ['', '<table><td></table>', 56, true];
        yield 'rows closed around their cell, in steps' => ['', '<table><tr><td></tr></td></table>', 333, true];
        yield 'tables closed in a button, in steps' => ['', '<table><button></table>', 40, true];
        yield 'blocks closed in a cell, in steps' => ['', '<div><td></div></td>', 48, true];
        yield 'blocks closed in a button, in steps' => ['', '<div><button></div></button>', 48, true];
        yield 'forms, in steps' => ['', '<form><div></form></div>', 625, true];
        yield 'forms closed in a cell, in steps' => ['', '<form><td></form></td>', 48, true];
        yield 'forms closed in a button, in steps' => ['', '<form><button></form></button>', 48, true];
        yield 'frames, in steps' => ['', '<frameset></frameset>', 69, true];
        yield 'unknown elements closed around a block, in steps' => ['', '<x-a><div></x-a></div>', 48, true];
        yield 'unknown elements closed around another, in steps' => ['', '<x-a><x-b></x-a></x-b>', 625, true];
        yield 'integration points outside a drawing, in steps' => ['', '<desc><div></desc></div>', 48, true];
        yield 'integration points, in steps' => ['', '<svg><desc></desc></svg>', 625, true];
        yield 'images in a drawing, in steps' => ['', '<svg><image></svg>', 833, true];
        yield 'drawings, in steps' => ['', '<svg></svg>', 1_666, true];
        yield 'a formatting element in two blocks, in steps' => ['', '<div><i></div><div></i></div>', 312, true];
        yield 'formatting elements in blocks, in steps' => ['', '<div><i><u></div></u></i>', 238, true];
        yield 'closed drawings, in steps' => ['', '<svg><path/><x-a></svg>', 625, true];
        yield 'empty shapes, in steps' => ['<b a="'.str_repeat('a', 2000).'"><svg>', '<path d/>', 1_249, true];
        yield 'empty shapes with a space, in steps' => ['', '<svg><path d="M0" / ><path d=a/></svg><div>', 43, true];
        yield 'empty elements outside a drawing, in steps' => ['', '<x-a/><x-b />', 49, true];
        yield 'empty links in a drawing, in steps' => ['', '<svg><a/></svg>', 40, true];
        yield 'empty elements that leave a drawing, in steps' => ['', '<svg><b/></svg>', 40, true];
        yield 'shapes after an element that leaves a drawing, in steps' => ['', '<svg><p></p><path/></svg>', 43, true];
        yield 'shapes after a line break in a drawing, in steps' => ['', '<svg><br><path/></svg>', 34, true];
        yield 'shapes after an end that leaves a drawing, in steps' => ['', '<div><svg></div><path/></svg>', 43, true];
        yield 'shapes after the end of a paragraph, in steps' => ['', '<svg></p><path/></svg>', 49, true];
        yield 'shapes after the end of a line break, in steps' => ['', '<svg></br><path/></svg>', 49, true];
        yield 'shapes after a formatting end, in steps' => ['', '<i><svg></i><path/></svg>', 42, true];
        yield 'shapes after a formatting end in a drawing, in steps' => ['', '<svg><a></a><path/></svg>', 454, true];
        yield 'shapes in an integration point, in steps' => ['', '<svg><desc><path/></desc></svg>', 25, true];
        yield 'shapes in a list of choices, in steps' => ['', '<select><svg><path/></svg></select>', 42, true];
        yield 'shapes in frames, in steps' => ['<frameset>', '<svg><path/></svg>', 55, true];
        yield 'integration points around a formatting element, in steps' => ['', '<p><b></p><svg><desc></desc></svg></b>', 17, true];
        yield 'integration points around an element, in steps' => ['', '<svg><desc><x-a></desc></x-a></svg>', 27, true];
        yield 'shapes in a formula, in steps' => ['', '<math><path/></math>', 56, true];
        yield 'empty values, in steps' => ['', '<br a="">', 5_000, true];
        yield 'a script closed by capitals in its comment, in steps' => ['', '<script><!--<b></SCRIPT>', 1_666, true];
        yield 'shapes whose value ends by a slash, in steps' => ['<svg>', '<path d=a/>', 98, true];
        yield 'shapes left open, in steps' => ['<svg>', '<path d="M0" >', 98, true];
        yield 'empty shapes without attribute, in steps' => ['<svg>', '<path />', 2_499, true];
        yield 'empty paragraphs in a drawing, in steps' => ['', '<svg><p/></svg>', 40, true];
        yield 'unknown elements closed around a row, in steps' => ['', '<table><x-a><tr></x-a></table>', 30, true];
        yield 'unknown elements closed around a choice, in steps' => ['', '<x-a><option></x-a>', 40, true];
        yield 'elements whose name ends like a heading, in steps' => ['', '<x-h1></x-h2>', 69, true];
        yield 'elements whose name starts like a heading, in steps' => ['', '<h1-a></h2-a>', 69, true];
        yield 'shapes after a missing end, in steps' => ['', '<svg></x-a><path/></svg>', 714, true];
        yield 'items in the list of an item, in steps' => ['', '<li><ul><li><x-a></ul></li>', 294, true];
        yield 'items in the ordered list of an item, in steps' => ['', '<li><ol><li><x-a></ol></li>', 294, true];
        yield 'terms in the list of a definition, in steps' => ['', '<dd><dl><dt><x-a></dl></dd>', 294, true];
        yield 'an item in a block, in steps' => ['', '<div><li></div>', 833, true];
        yield 'a term in a block, in steps' => ['', '<div><dt></div>', 833, true];
        yield 'a row in a block, in steps' => ['', '<div><tr><x-a></div>', 34, true];
        yield 'cells closed around a block, in steps' => ['', '<td><div></td></div>', 625, true];
        yield 'ends of missing formatting elements in a block, in steps' => ['<b a="'.str_repeat('a', 2000).'"><div>', '</i>', 1_249, true];
        yield 'formatting elements closed around many blocks, in steps' => ['', '<i><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div><div></i>', 4, true];
    }

    /**
     * @param int<1, max> $greatest
     */
    #[DataProvider('bounds')]
    public function testTheBoundOfAPage(string $start, string $piece, int $greatest, bool $inSteps = false): void
    {
        $maxMemory = $inSteps ? HtmlGuard::MAX_MEMORY : 256 * 1024;
        $maxSteps = $inSteps ? 5_000 : HtmlGuard::MAX_STEPS;

        self::assertTrue(HtmlGuard::accepts($start.str_repeat($piece, $greatest), $maxMemory, $maxSteps));
        self::assertFalse(HtmlGuard::accepts($start.str_repeat($piece, $greatest + 1), $maxMemory, $maxSteps));
    }
}
