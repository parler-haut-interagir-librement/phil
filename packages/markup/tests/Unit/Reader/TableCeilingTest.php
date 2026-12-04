<?php

declare(strict_types=1);

namespace Phil\Markup\Tests\Unit\Reader;

use Phil\Markup\Reader\BBCode\BBCodeReader;
use Phil\Markup\Reader\BBCode\Builder;
use Phil\Markup\Reader\Html\HtmlReader;
use Phil\Markup\Reader\Html\Walker;
use Phil\Markup\Reader\Markdown\BlockParser;
use Phil\Markup\Reader\Markdown\Inline;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Markup\Reader\Reading;
use Phil\Markup\Reader\Tables;
use Phil\Ujo\Type\TableGrid;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * A table keeps sixty-four cells in a row and no span reaches past the sixty-fourth column, whatever the format: the
 * empty cells added to even out its rows grow with their number, not with its square. A header of thousands of cells
 * over rows of one, or cells spanning a hundred columns, or rows spanning rows that push the next ones to the right,
 * would otherwise give millions of cells from a few kilobytes.
 */
#[CoversClass(Tables::class)]
#[CoversClass(BlockParser::class)]
#[CoversClass(Walker::class)]
#[CoversClass(Builder::class)]
final class TableCeilingTest extends TestCase
{
    /**
     * @return iterable<string, array{int, list<string>}>
     */
    public static function widths(): iterable
    {
        yield 'sixty-four cells' => [64, ['1', '63', '64']];
        yield 'sixty-five cells' => [65, ['1', '63', '64 65']];
        yield 'sixty-six cells' => [66, ['1', '63', '64 65 66']];
    }

    /**
     * A Markdown header past sixty-four cells has the text of the others joined to the last, a row as many cells as the
     * header, sixty-four at most, and a shorter row is made as long.
     *
     * @param list<string> $kept
     */
    #[DataProvider('widths')]
    public function testAMarkdownRowKeepsSixtyFourCells(int $width, array $kept): void
    {
        $header = implode('|', range(1, $width));
        $long = implode('|', range(1, $width + 4));
        $content = $this->content(new MarkdownReader()->read($header."\n".str_repeat('-|', $width)."\nx\n".$long));

        self::assertCount(3, $content);
        self::assertSame([64, 64, 64], array_map(\count(...), $content));
        self::assertSame($kept, [$content[0][0], $content[0][62], $content[0][63]]);
        self::assertSame($kept, [$content[2][0], $content[2][62], $content[2][63]], 'The cells past the header are left out.');
        self::assertSame(['x', ...array_fill(0, 63, '')], $content[1]);
    }

    public function testANarrowMarkdownTableIsMadeAsWideAsItsHeader(): void
    {
        $content = $this->content(new MarkdownReader()->read("a|b|c\n-|-|-\nd\ne|f|g|h\ni \\| j|k"));

        self::assertSame([['a', 'b', 'c'], ['d', '', ''], ['e', 'f', 'g'], ['i | j', 'k', '']], $content);
    }

    /**
     * A row of escaped pipes is one cell, the pipes its text.
     */
    public function testARowOfEscapedPipesIsOneCell(): void
    {
        $content = $this->content(new MarkdownReader()->read("a|b\n-|-\n".str_repeat('\\|', 1000)));

        self::assertSame([['a', 'b'], [str_repeat('|', 1000), '']], $content);
    }

    /**
     * An HTML row past sixty-four cells has the text of the others joined to the last, which keeps its own kind.
     */
    public function testAnHtmlRowKeepsSixtyFourCells(): void
    {
        $cells = '';

        for ($cell = 1; $cell <= 66; ++$cell) {
            $cells .= '<td>'.$cell.'</td>';
        }

        $content = $this->content(new HtmlReader()->read('<table><tr>'.$cells.'</tr><tr><td>x</td></tr></table>'));

        self::assertSame([64, 64], array_map(\count(...), $content));
        self::assertSame(['1', '63', '64 65 66'], [$content[0][0], $content[0][62], $content[0][63]]);
        self::assertSame(['x', ...array_fill(0, 63, '')], $content[1]);
    }

    /**
     * @return iterable<string, array{string, list<mixed>, int}>
     */
    public static function spans(): iterable
    {
        yield 'a span past the last column' => [
            '[td colspan=100]a[td colspan=100]b',
            [['text' => 'a', 'colspan' => 64], ['text' => 'b']],
            65,
        ];
        yield 'a span narrowed to the last column' => [
            str_repeat('[td]x', 62).'[td colspan=5]a[td]b',
            [['text' => 'a', 'colspan' => 2], ['text' => 'b']],
            65,
        ];
        yield 'a span from the last column' => [
            str_repeat('[td]x', 63).'[td colspan=5]a',
            ['x', 'a'],
            64,
        ];
        yield 'a span that fits' => [
            str_repeat('[td]x', 61).'[td colspan=3]a',
            [['text' => 'a', 'colspan' => 3]],
            64,
        ];
    }

    /**
     * A cell spans no column past the sixty-fourth; one that starts at or past it spans one.
     *
     * @param list<mixed> $last the last cells of the first row
     */
    #[DataProvider('spans')]
    public function testASpanReachesNoColumnPastTheSixtyFourth(string $cells, array $last, int $width): void
    {
        $content = $this->content(new BBCodeReader()->read('[table][tr]'.$cells.'[tr][td]c[/table]'));

        self::assertSame($last, \array_slice($content[0], -\count($last)));
        self::assertSame([$width, $width], array_column(TableGrid::layout($content), 0));
    }

    /**
     * Rows of cells that span rows push the next ones to the right; a cell pushed past the sixty-fourth column spans
     * one row, so that no row is pushed further, and a cell before it keeps its span.
     */
    public function testRowsSpanningRowsPushTheNextOnesNoFurtherThanTwiceTheLimit(): void
    {
        $row = '[tr]'.str_repeat('[td rowspan=1000]a', 64);
        $content = $this->content(new BBCodeReader()->read('[table]'.str_repeat($row, 5).'[/table]'));

        self::assertSame([128, 128, 128, 128, 128], array_column(TableGrid::layout($content), 0));
        self::assertSame(['text' => 'a', 'rowspan' => 1000], $content[0][0]);
        self::assertSame(['text' => 'a'], $content[1][0], 'A cell that starts past the last column spans one row.');

        $content = $this->content(new BBCodeReader()->read('[table][tr]'.str_repeat('[td]x', 63).'[td rowspan=2]a[tr][td]b[/table]'));

        self::assertSame(['text' => 'a', 'rowspan' => 2], $content[0][63]);
    }

    /**
     * A cell spanning rows covers its column in the rows below it, as many as it spans, and those rows are laid out
     * after it: their spans are narrowed from the columns they really start at.
     */
    public function testACellSpanningRowsPushesTheRowsItCovers(): void
    {
        $row = '[tr]'.str_repeat('[td]x', 61).'[td colspan=5]p';
        $content = $this->content(new BBCodeReader()->read('[table][tr][td rowspan=4]r'.str_repeat('[td]x', 63).str_repeat($row, 4).'[/table]'));

        self::assertSame([['text' => 'r', 'rowspan' => 4], ['text' => 'x']], \array_slice($content[0], 0, 2));
        self::assertSame([2, 2, 2, 3], array_map(static fn (array $cells): mixed => \is_array($cells[61]) ? $cells[61]['colspan'] ?? 1 : 1, \array_slice($content, 1)));
    }

    /**
     * A row of cells that span no rows covers nothing below it, and a cell spanning rows covers no column past its
     * own.
     */
    public function testOnlyTheColumnsOfACellSpanningRowsAreCovered(): void
    {
        $row = '[tr]'.str_repeat('[td]x', 61).'[td colspan=5]p';
        $content = $this->content(new BBCodeReader()->read('[table][tr][td rowspan=2]r'.str_repeat('[td]x', 63).$row.'[/table]'));

        self::assertSame(['text' => 'p', 'colspan' => 2], $content[1][61]);

        $content = $this->content(new BBCodeReader()->read('[table][tr]'.str_repeat('[td]x', 63).'[td colspan=2]y'.$row.'[/table]'));

        self::assertSame(['text' => 'p', 'colspan' => 3], $content[1][61]);
    }

    /**
     * In the rich form, a header cell is marked as such outside the heading row only.
     */
    public function testAHeaderCellIsMarkedOutsideTheHeadingRowOnly(): void
    {
        $content = $this->content(new BBCodeReader()->read('[table][tr][th]a[th colspan=2]b[tr][td]c[th]d[td]e[/table]'));

        self::assertSame([[['text' => 'a'], ['text' => 'b', 'colspan' => 2]], [['text' => 'c'], ['text' => 'd', 'header' => true], ['text' => 'e']]], $content);
    }

    /**
     * @return iterable<string, array{?string, ?string, ?string, array<string, int|string>}>
     */
    public static function layouts(): iterable
    {
        yield 'nothing' => [null, null, null, []];
        yield 'spans of one' => ['1', '1', null, []];
        yield 'spans that are not numbers' => ['x', 'y', null, []];
        yield 'spans of two' => ['2', '2', null, ['colspan' => 2, 'rowspan' => 2]];
        yield 'spans past their maximum' => ['500', '5000', null, ['colspan' => 100, 'rowspan' => 1000]];
        yield 'an alignment with spaces' => [null, null, ' Center ', ['align' => 'center']];
        yield 'an alignment of no choice' => [null, null, 'justify', []];
    }

    /**
     * @param array<string, int|string> $layout
     */
    #[DataProvider('layouts')]
    public function testTheLayoutOfACellKeepsItsValidValues(?string $colspan, ?string $rowspan, ?string $align, array $layout): void
    {
        self::assertSame($layout, Tables::layout($colspan, $rowspan, $align));
    }

    public function testCellsUnderTheLimitAreFoldedAsWritten(): void
    {
        $cells = array_map(static fn (int $cell): array => ['text' => Inline::markdown((string) $cell), 'header' => false], range(1, 64));

        self::assertSame($cells, Tables::folded($cells));
        $cells[63] = ['text' => $cells[63]['text'], 'header' => true];

        self::assertEquals(['text' => Inline::join([Inline::markdown('64'), Inline::markdown('65')], ' '), 'header' => true], Tables::folded([...$cells, ['text' => Inline::markdown('65'), 'header' => false]])[63], 'The last cell keeps its own kind.');
    }

    /**
     * The rows of the only table of a reading.
     *
     * @return list<list<mixed>>
     */
    private function content(Reading $reading): array
    {
        $content = $reading->document->blocks[0]->data['content'] ?? null;
        self::assertIsArray($content);

        /** @var list<list<mixed>> $content */
        return $content;
    }
}
