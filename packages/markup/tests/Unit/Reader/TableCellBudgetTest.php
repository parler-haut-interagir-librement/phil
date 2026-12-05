<?php

declare(strict_types=1);

namespace Phil\Markup\Tests\Unit\Reader;

use InvalidArgumentException;
use Phil\Markup\Adapter\DefaultCompiler;
use Phil\Markup\Exception\InputTooComplex;
use Phil\Markup\Exception\MarkupException;
use Phil\Markup\Level;
use Phil\Markup\MarkupFormat;
use Phil\Markup\Reader\BBCode\BBCodeReader;
use Phil\Markup\Reader\BBCode\Builder;
use Phil\Markup\Reader\Creole\CreoleReader;
use Phil\Markup\Reader\DokuWiki\DokuWikiReader;
use Phil\Markup\Reader\Html\HtmlReader;
use Phil\Markup\Reader\Html\Walker;
use Phil\Markup\Reader\Markdown\BlockParser;
use Phil\Markup\Reader\Markdown\Context;
use Phil\Markup\Reader\Markdown\MarkdownReader;
use Phil\Markup\Reader\MarkupReader;
use Phil\Markup\Reader\MediaWiki\MediaWikiReader;
use Phil\Markup\Reader\Reading;
use Phil\Markup\Reader\Tables;
use Phil\Markup\Reader\Wiki\Pipeline;
use Phil\Markup\Reader\Wiki\Structures;
use Phil\Ujo\Block;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The budget of table cells of a document, in every format with tables: the cells written and the empty ones added to
 * even out the rows count together, over all the tables of the source, and one cell past the budget refuses the source
 * whole. A cell takes one to two kilobytes once read, whatever the byte or two that wrote it: without a budget, a source
 * of a megabyte full of cells, or of short rows under a wide header, took hundreds of megabytes.
 */
#[CoversClass(Context::class)]
#[CoversClass(Tables::class)]
#[CoversClass(BlockParser::class)]
#[CoversClass(Builder::class)]
#[CoversClass(Walker::class)]
#[CoversClass(Structures::class)]
#[CoversClass(Pipeline::class)]
#[CoversClass(MarkdownReader::class)]
#[CoversClass(BBCodeReader::class)]
#[CoversClass(MediaWikiReader::class)]
#[CoversClass(DokuWikiReader::class)]
#[CoversClass(CreoleReader::class)]
#[CoversClass(HtmlReader::class)]
#[CoversClass(DefaultCompiler::class)]
#[CoversClass(InputTooComplex::class)]
final class TableCellBudgetTest extends TestCase
{
    /**
     * Each format with tables, and the source of a table of two rows of three cells, the second row full or of one cell.
     *
     * @return iterable<string, array{MarkupFormat, string}>
     */
    public static function tables(): iterable
    {
        $formats = [
            'Markdown' => [MarkupFormat::Markdown, "a|b|c\n-|-|-\nd|e|f", "a|b|c\n-|-|-\nd"],
            'BBCode' => [MarkupFormat::BBCode, '[table][tr][td]a[td]b[td]c[tr][td]d[td]e[td]f[/table]', '[table][tr][td]a[td]b[td]c[tr][td]d[/table]'],
            'MediaWiki' => [MarkupFormat::MediaWiki, "{|\n|a||b||c\n|-\n|d||e||f\n|}", "{|\n|a||b||c\n|-\n|d\n|}"],
            'DokuWiki' => [MarkupFormat::DokuWiki, "|a|b|c|\n|d|e|f|", "|a|b|c|\n|d|"],
            'Creole' => [MarkupFormat::Creole, "|a|b|c|\n|d|e|f|", "|a|b|c|\n|d|"],
            'HTML' => [MarkupFormat::Html, '<table><tr><td>a<td>b<td>c<tr><td>d<td>e<td>f</table>', '<table><tr><td>a<td>b<td>c<tr><td>d</table>'],
        ];

        foreach ($formats as $name => [$format, $full, $short]) {
            yield $name.', rows full' => [$format, $full];
            yield $name.', a short row made as long' => [$format, $short];
        }
    }

    public function testTheDefaultBudgetReadsATableOfSixteenThousandCells(): void
    {
        self::assertSame(16_384, MarkupReader::DEFAULT_MAX_TABLE_CELLS);

        $row = implode('|', array_fill(0, 16, 'a'));
        $table = $row."\n".str_repeat('-|', 16)."\n".str_repeat($row."\n", 1_023);

        self::assertCount(1_024, $this->content(new MarkdownReader()->read($table)));

        $this->expectException(InputTooComplex::class);
        $this->expectExceptionMessageIsOrContains('The tables of the input hold more than 16384 cells.');

        new MarkdownReader()->read($table.'b');
    }

    /**
     * A table of six cells, written or added, is read under a budget of six and refused under a budget of five.
     */
    #[DataProvider('tables')]
    public function testATableOfOneCellMoreThanTheBudgetIsRefused(MarkupFormat $format, string $source): void
    {
        self::assertSame([3, 3], array_map(\count(...), $this->content($this->reader($format, 6)->read($source))));

        try {
            $this->reader($format, 5)->read($source);
            self::fail('A table of six cells was read under a budget of five.');
        } catch (InputTooComplex $inputTooComplex) {
            self::assertSame('The tables of the input hold more than 5 cells.', $inputTooComplex->getMessage());
            self::assertSame('cells', $inputTooComplex->budget);
            self::assertSame(5, $inputTooComplex->limit);
            self::assertInstanceOf(MarkupException::class, $inputTooComplex);
            self::assertInstanceOf(InvalidArgumentException::class, $inputTooComplex);
        }
    }

    /**
     * The budget is the document's: the cells of each table add up.
     */
    #[DataProvider('tables')]
    public function testTheCellsOfEveryTableOfTheDocumentAddUp(MarkupFormat $format, string $source): void
    {
        $twice = $source."\n\nbetween\n\n".$source;

        self::assertCount(3, $this->reader($format, 12)->read($twice)->document->blocks);

        $this->expectException(InputTooComplex::class);

        $this->reader($format, 11)->read($twice);
    }

    /**
     * @return iterable<string, array{MarkupFormat, string}>
     */
    public static function wideRows(): iterable
    {
        $cells = range(1, 66);

        yield 'Markdown' => [MarkupFormat::Markdown, implode('|', $cells)."\n".str_repeat('-|', 66)];
        yield 'BBCode' => [MarkupFormat::BBCode, '[table][tr][td]'.implode('[td]', $cells).'[/table]'];
        yield 'MediaWiki' => [MarkupFormat::MediaWiki, "{|\n|".implode('||', $cells)."\n|}"];
        yield 'DokuWiki' => [MarkupFormat::DokuWiki, '|'.implode('|', $cells).'|'];
        yield 'HTML' => [MarkupFormat::Html, '<table><tr><td>'.implode('<td>', $cells).'</table>'];
    }

    /**
     * A row of sixty-six cells keeps sixty-four, the text of the others joined to the last, and counts sixty-four.
     */
    #[DataProvider('wideRows')]
    public function testTheCellsJoinedToTheLastAreNotCounted(MarkupFormat $format, string $source): void
    {
        self::assertSame([64], array_map(\count(...), $this->content($this->reader($format, 64)->read($source))));

        $this->expectException(InputTooComplex::class);

        $this->reader($format, 63)->read($source);
    }

    /**
     * Short rows under a wide header, the shape the budget is for: a megabyte of them is refused once the budget is
     * spent, long before the cells a reading without a budget would add.
     */
    public function testShortRowsUnderAWideHeaderAreRefusedAtTheBudget(): void
    {
        $hostile = str_repeat('a|', 64)."\n".str_repeat('-|', 64)."\n".str_repeat("a\n", 90_000);
        $start = hrtime(true);

        try {
            new MarkdownReader()->read($hostile);
            self::fail('Short rows under a wide header were read past the budget.');
        } catch (InputTooComplex $inputTooComplex) {
            self::assertSame(MarkupReader::DEFAULT_MAX_TABLE_CELLS, $inputTooComplex->limit);
        }

        self::assertLessThan(5_000_000_000, hrtime(true) - $start, 'The source is refused before its rows are read.');
    }

    public function testTheCompilerGivesItsBudgetToEachReader(): void
    {
        $compiler = new DefaultCompiler(maxTableCells: 6);

        self::assertStringContainsString('<table', $compiler->compileFor("a|b|c\n-|-|-\nd", MarkupFormat::Markdown, Level::All));

        foreach ([MarkupFormat::Markdown, MarkupFormat::BBCode, MarkupFormat::MediaWiki, MarkupFormat::DokuWiki, MarkupFormat::Creole, MarkupFormat::Html] as $format) {
            try {
                $compiler->reader($format)->read($this->source($format));
                self::fail(\sprintf('A table of eight cells was read in %s under a budget of six.', $format->value));
            } catch (InputTooComplex $inputTooComplex) {
                self::assertSame(6, $inputTooComplex->limit, $format->value);
            }
        }

        self::assertStringContainsString('<table', new DefaultCompiler()->compileFor($this->source(MarkupFormat::Markdown), MarkupFormat::Markdown, Level::All));
    }

    /**
     * The reader of a format with tables under a budget of cells.
     *
     * @param positive-int $cells
     */
    private function reader(MarkupFormat $format, int $cells): MarkupReader
    {
        return match ($format) {
            MarkupFormat::Markdown => new MarkdownReader(maxTableCells: $cells),
            MarkupFormat::BBCode => new BBCodeReader(maxTableCells: $cells),
            MarkupFormat::MediaWiki => new MediaWikiReader(maxTableCells: $cells),
            MarkupFormat::DokuWiki => new DokuWikiReader(maxTableCells: $cells),
            MarkupFormat::Creole => new CreoleReader(maxTableCells: $cells),
            default => new HtmlReader(maxTableCells: $cells),
        };
    }

    /**
     * A table of two rows of four cells in a format.
     */
    private function source(MarkupFormat $format): string
    {
        return match ($format) {
            MarkupFormat::Markdown => "a|b|c|d\n-|-|-|-\ne|f|g|h",
            MarkupFormat::BBCode => '[table][tr][td]a[td]b[td]c[td]d[tr][td]e[td]f[td]g[td]h[/table]',
            MarkupFormat::MediaWiki => "{|\n|a||b||c||d\n|-\n|e||f||g||h\n|}",
            MarkupFormat::DokuWiki, MarkupFormat::Creole => "|a|b|c|d|\n|e|f|g|h|",
            default => '<table><tr><td>a<td>b<td>c<td>d<tr><td>e<td>f<td>g<td>h</table>',
        };
    }

    /**
     * The rows of the only table of a reading.
     *
     * @return list<list<mixed>>
     */
    private function content(Reading $reading): array
    {
        $tables = array_values(array_filter($reading->document->blocks, static fn (Block $block): bool => 'table' === $block->type));
        self::assertCount(1, $tables);
        $content = $tables[0]->data['content'] ?? null;
        self::assertIsArray($content);

        /** @var list<list<mixed>> $content */
        return $content;
    }
}
