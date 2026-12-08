<?php

declare(strict_types=1);

namespace Phil\Markup\Tests\Unit\Reader;

use Phil\Markup\Exception\InputTooComplex;
use Phil\Markup\Reader\BBCode\BBCodeReader;
use Phil\Markup\Reader\BBCode\Builder;
use Phil\Markup\Reader\BBCode\Node;
use Phil\Markup\Reader\BBCode\Parser;
use Phil\Markup\Reader\MarkupReader;
use Phil\Markup\Reader\Tables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The rows and cells of BBCode tables bounded as the tags are lexed: a tag takes some 400 bytes once read, so that a
 * source of half a megabyte of `[tr][td]x` took 80 MB before the builder spent its budget of cells, and a row of
 * cells past the sixty-fourth, folded into it one at a time, took time in the square of their number.
 */
#[CoversClass(Parser::class)]
#[CoversClass(Builder::class)]
#[CoversClass(BBCodeReader::class)]
#[CoversClass(Node::class)]
#[CoversClass(Tables::class)]
#[CoversClass(InputTooComplex::class)]
final class BBCodeTableTagBudgetTest extends TestCase
{
    public function testTheParserOpensAsManyRowsAsTheBudgetAndRefusesOneMore(): void
    {
        $table = new Parser(3)->parse('[table][tr][tr][tr][/table]')->children[0];

        self::assertInstanceOf(Node::class, $table);
        self::assertCount(3, $table->children);
        $this->assertRefused(3, static fn (): Node => new Parser(3)->parse('[table][tr][tr][tr][tr][/table]'));
    }

    public function testEmptyRowsPastTheBudgetAreRefusedThoughTheyHoldNoCell(): void
    {
        self::assertSame('table', new BBCodeReader(maxTableCells: 2)->read('[table][tr][tr][/table]')->document->blocks[0]->type);
        $this->assertRefused(2, static fn (): mixed => new BBCodeReader(maxTableCells: 2)->read('[table][tr][tr][tr][/table]'));
    }

    public function testTheCellsKeptCountOverEveryRow(): void
    {
        $row = '[tr]'.str_repeat('[td]a', Tables::MAX_CELLS);

        new Parser(2 * Tables::MAX_CELLS)->parse('[table]'.$row.$row.'[/table]');

        $this->assertRefused(Tables::MAX_CELLS, static fn (): Node => new Parser(Tables::MAX_CELLS)->parse('[table]'.$row.$row.'[/table]'));
    }

    public function testTheCellsFoldedIntoTheLastOfTheirRowAreBoundedApart(): void
    {
        $row = static fn (int $cells): string => '[table][tr]'.str_repeat('[th]a', $cells).'[/table]';

        $content = new BBCodeReader(maxTableCells: Tables::MAX_CELLS)->read($row(2 * Tables::MAX_CELLS))->document->blocks[0]->data['content'] ?? null;

        self::assertIsArray($content);
        self::assertIsArray($content[0]);
        self::assertCount(Tables::MAX_CELLS, $content[0]);
        $this->assertRefused(Tables::MAX_CELLS, static fn (): mixed => new BBCodeReader(maxTableCells: Tables::MAX_CELLS)->read($row(2 * Tables::MAX_CELLS + 1)));
    }

    public function testATagLeftAsWrittenPastTheDepthIsNotCounted(): void
    {
        $deep = str_repeat('[b]', Parser::MAX_DEPTH - 1).'[table][tr][tr]';

        self::assertCount(1, new Parser(1)->parse($deep)->children);
    }

    public function testRowsOfATableNestedInACellCountWithTheirOwnRow(): void
    {
        $nested = '[table][tr][td]a[table][tr]'.str_repeat('[td]b', Tables::MAX_CELLS).'[/table][td]c[/table]';

        new Parser(Tables::MAX_CELLS + 2)->parse($nested);

        $this->assertRefused(Tables::MAX_CELLS + 1, static fn (): Node => new Parser(Tables::MAX_CELLS + 1)->parse($nested));
    }

    /**
     * Half a megabyte of rows is refused at the budget, before the builder reads one of them.
     */
    public function testAHostileSourceOfRowsIsRefusedInLittleMemory(): void
    {
        $hostile = '[table]'.str_repeat('[tr][td]x', 62_000);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $this->assertRefused(MarkupReader::DEFAULT_MAX_TABLE_CELLS, static fn (): mixed => new BBCodeReader()->read($hostile));

        self::assertLessThan(32 * 1_048_576, memory_get_peak_usage() - $before);
    }

    /**
     * A row of sixteen thousand cells, all but sixty-three folded into the last, joined once.
     */
    public function testAWideRowIsFoldedInLinearTime(): void
    {
        $cells = MarkupReader::DEFAULT_MAX_TABLE_CELLS - 1;
        $start = hrtime(true);

        $content = new BBCodeReader()->read('[table][tr]'.str_repeat('[td]x', $cells).'[/table]')->document->blocks[0]->data['content'] ?? null;

        self::assertLessThan(3_000_000_000, hrtime(true) - $start);
        self::assertIsArray($content);
        self::assertIsArray($content[0]);
        self::assertSame(rtrim(str_repeat('x ', $cells - Tables::MAX_CELLS + 1)), $content[0][Tables::MAX_CELLS - 1]);
    }

    /**
     * @param callable(): mixed $read
     */
    private function assertRefused(int $limit, callable $read): void
    {
        try {
            $read();
            self::fail('The source was read past its budget of table cells.');
        } catch (InputTooComplex $inputTooComplex) {
            self::assertSame('cells', $inputTooComplex->budget);
            self::assertSame($limit, $inputTooComplex->limit);
        }
    }
}
