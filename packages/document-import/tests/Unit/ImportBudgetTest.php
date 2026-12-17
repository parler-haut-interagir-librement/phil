<?php

declare(strict_types=1);

namespace Phil\DocumentImport\Tests\Unit;

use Phil\DocumentImport\DocumentImporter;
use Phil\DocumentImport\Exception\LimitExceeded;
use Phil\DocumentImport\Format;
use Phil\DocumentImport\Imported;
use Phil\DocumentImport\Internal\Archive;
use Phil\DocumentImport\Internal\Builder;
use Phil\DocumentImport\Internal\Docx\DocxReader;
use Phil\DocumentImport\Internal\Odt\OdtReader;
use Phil\DocumentImport\Limits;
use Phil\DocumentImport\Tests\Unit\Fixture\Docx;
use Phil\DocumentImport\Tests\Unit\Fixture\Odt;
use Phil\DocumentImport\Tests\Unit\Fixture\Zip;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * What an archive lists, the spaces an OpenDocument text repeats and the cells its tables and those of a DOCX lay
 * out, counted against the limits before they are made.
 */
#[CoversClass(DocumentImporter::class)]
#[CoversClass(Archive::class)]
#[CoversClass(Builder::class)]
#[CoversClass(OdtReader::class)]
#[CoversClass(DocxReader::class)]
#[CoversClass(Limits::class)]
final class ImportBudgetTest extends TestCase
{
    public function testTheNewLimitsHaveTheirDefaults(): void
    {
        self::assertSame([10_000, 1_000_000], [new Limits()->entries, new Limits()->cells]);
        self::assertSame([3, 4], [new Limits(entries: 3)->entries, new Limits(cells: 4)->cells]);
    }

    public function testTheSpacesOfAnOdtAreCountedAgainstTheTextLimitBeforeTheyAreMade(): void
    {
        $paragraph = '<text:p>a<text:s text:c="6"/>b<text:s/>c<text:s text:c="0"/>d<text:s text:c="-3"/>e</text:p>';

        self::assertSame('a      b c d e', $this->odt($paragraph, new Limits(textBytes: 9))->document->blocks[0]->data['text']);
        $this->expectExceptionObject(LimitExceeded::because('The document repeats more than 8 bytes of text.'));
        $this->odt($paragraph, new Limits(textBytes: 8));
    }

    public function testAHugeCountOfSpacesIsRefusedWithoutMakingThem(): void
    {
        $this->expectExceptionObject(LimitExceeded::because('The document repeats more than 67108864 bytes of text.'));
        $this->odt('<text:p><text:s text:c="99999999999999999999"/></text:p>', new Limits());
    }

    public function testANestedTableOfAnOdtIsReadOnceThroughItsOwnCells(): void
    {
        $imported = $this->odt($this->nested(3), new Limits(depth: 2, cells: 3));

        self::assertSame([['level0<br>level1<br>level2']], $imported->document->blocks[0]->data['content']);
        self::assertSame(2, $imported->report->toArray()[0]['count']);
    }

    public function testTablesNestedDeeperThanTheLimitAreRefused(): void
    {
        $this->expectExceptionObject(LimitExceeded::because('The document nests tables deeper than 1.'));
        $this->odt($this->nested(3), new Limits(depth: 1));
    }

    public function testTablesSideBySideInsideATableAreNestedOnce(): void
    {
        $nested = '<table:table><table:table-row><table:table-cell><text:p>in</text:p></table:table-cell></table:table-row></table:table>';
        $cell = '<table:table-cell>'.$nested.'</table:table-cell>';

        self::assertSame([['in', 'in', 'in']], $this->odt('<table:table><table:table-row>'.$cell.$cell.$cell.'</table:table-row></table:table>', new Limits(depth: 1))->document->blocks[0]->data['content']);
    }

    public function testTheCellsOfNestedTablesAreCounted(): void
    {
        $this->expectExceptionObject(LimitExceeded::because('The tables of the document hold more than 2 cells.'));
        $this->odt($this->nested(3), new Limits(cells: 2));
    }

    public function testTheRepeatedRowsAndColumnsOfAnOdtAreCountedBeforeTheyAreLaidOut(): void
    {
        $table = '<table:table><table:table-header-rows><table:table-row table:number-rows-repeated="2"><table:table-cell table:number-columns-repeated="3"/><table:covered-table-cell/></table:table-row></table:table-header-rows>'
            .'<table:table-row><table:table-cell/></table:table-row></table:table>';

        self::assertSame([['', '', '', ''], ['', '', '', ''], ['', '', '', '']], $this->odt($table, new Limits(cells: 12))->document->blocks[0]->data['content']);
        $this->expectExceptionObject(LimitExceeded::because('The tables of the document hold more than 11 cells.'));
        $this->odt($table, new Limits(cells: 11));
    }

    public function testTheCellsOfAllTheTablesOfAnOdtShareTheLimit(): void
    {
        $table = '<table:table><table:table-row><table:table-cell/><table:table-cell/></table:table-row></table:table>';

        self::assertCount(2, $this->odt($table.$table, new Limits(cells: 4))->document->blocks);
        $this->expectExceptionObject(LimitExceeded::because('The tables of the document hold more than 3 cells.'));
        $this->odt($table.$table, new Limits(cells: 3));
    }

    public function testTheSpansOfADocxAreCountedBeforeTheGridIsLaidOut(): void
    {
        $table = '<w:tbl><w:tr>'.$this->tc('<w:gridSpan w:val="4"/>').$this->tc('<w:gridSpan w:val="0"/>').'</w:tr><w:tr>'.$this->tc().'</w:tr></w:tbl>';

        self::assertSame([['', '', '', '', ''], ['', '', '', '', '']], $this->docx($table, new Limits(cells: 10))->document->blocks[0]->data['content']);
        $this->expectExceptionObject(LimitExceeded::because('The tables of the document hold more than 9 cells.'));
        $this->docx($table, new Limits(cells: 9));
    }

    public function testASpanOfADocxCountsAllTheColumnsItCovers(): void
    {
        $wide = '<w:tbl><w:tr>'.$this->tc('<w:gridSpan w:val="4"/>').'</w:tr></w:tbl>';
        $narrow = '<w:tbl><w:tr>'.$this->tc().'</w:tr></w:tbl>';

        self::assertCount(1, $this->docx($wide, new Limits(cells: 4))->document->blocks);

        try {
            $this->docx($wide.$narrow, new Limits(cells: 4));
            self::fail('A span is counted as fewer columns than it covers.');
        } catch (LimitExceeded $limitExceeded) {
            self::assertSame('The tables of the document hold more than 4 cells.', $limitExceeded->getMessage());
        }

        $this->expectExceptionObject(LimitExceeded::because('The tables of the document hold more than 4 cells.'));
        $this->docx('<w:tbl><w:tr>'.$this->tc('<w:gridSpan w:val="5"/>').'</w:tr></w:tbl>', new Limits(cells: 4));
    }

    public function testHugeSpansOfADocxAreRefusedWithoutLayingThemOut(): void
    {
        $span = $this->tc('<w:gridSpan w:val="9223372036854775807"/>');

        $this->expectExceptionObject(LimitExceeded::because('The tables of the document hold more than 1000000 cells.'));
        $this->docx('<w:tbl><w:tr>'.$span.$span.'</w:tr></w:tbl>', new Limits());
    }

    public function testTheCellsOfANestedTableOfADocxAreCounted(): void
    {
        $table = '<w:tbl><w:tr><w:tc><w:tbl><w:tr>'.$this->tc().$this->tc().'</w:tr></w:tbl></w:tc></w:tr></w:tbl>';

        self::assertCount(1, $this->docx($table, new Limits(cells: 3))->document->blocks);
        $this->expectExceptionObject(LimitExceeded::because('The tables of the document hold more than 2 cells.'));
        $this->docx($table, new Limits(cells: 2));
    }

    public function testAnArchiveListingMoreEntriesThanTheLimitIsRefusedBeforeTheyAreRead(): void
    {
        $bytes = Odt::text('<text:p>a</text:p>')->file('b', '')->bytes();

        self::assertCount(1, new DocumentImporter(limits: new Limits(entries: 3))->import($bytes, Format::Odt)->document->blocks);
        $this->expectExceptionObject(LimitExceeded::because('The archive holds more than 2 entries.'));
        new DocumentImporter(limits: new Limits(entries: 2))->import($bytes, Format::Odt);
    }

    public function testOnlyTheEntriesTheFormatAsksForAreRead(): void
    {
        $content = '<office:document-content xmlns:office="urn:oasis:names:tc:opendocument:xmlns:office:1.0" xmlns:text="urn:oasis:names:tc:opendocument:xmlns:text:1.0"><office:body><office:text><text:p>kept</text:p></office:text></office:body></office:document-content>';
        $bytes = Zip::of(['mimetype' => 'application/vnd.oasis.opendocument.text', 'content.xml' => $content, 'junk' => 'marker-of-the-entry'], ['junk']);

        // The checksum of the unused entry no longer matches its bytes: reading it would refuse the archive.
        $corrupted = str_replace('marker-of-the-entry', 'marker-of-the-ENTRY', $bytes);

        self::assertSame('kept', new DocumentImporter()->import($corrupted, Format::Odt)->document->blocks[0]->data['text']);
    }

    private function odt(string $text, Limits $limits): Imported
    {
        return new DocumentImporter(limits: $limits)->import(Odt::text($text)->bytes(), Format::Odt);
    }

    private function docx(string $body, Limits $limits): Imported
    {
        return new DocumentImporter(limits: $limits)->import(Docx::body($body)->bytes(), Format::Docx);
    }

    private function tc(string $properties = ''): string
    {
        return '<w:tc><w:tcPr>'.$properties.'</w:tcPr><w:p/></w:tc>';
    }

    /**
     * Tables each in the only cell of the one before, `$levels` of them, each cell holding the name of its level.
     */
    private function nested(int $levels): string
    {
        $table = '';

        for ($level = $levels - 1; $level >= 0; --$level) {
            $table = '<table:table><table:table-row><table:table-cell><text:p>level'.$level.'</text:p>'.$table.'</table:table-cell></table:table-row></table:table>';
        }

        return $table;
    }
}
