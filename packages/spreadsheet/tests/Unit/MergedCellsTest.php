<?php

declare(strict_types=1);

namespace Phil\Spreadsheet\Tests\Unit;

use Phil\Spreadsheet\CellRange;
use Phil\Spreadsheet\Exception\InvalidSpreadsheet;
use Phil\Spreadsheet\Exception\ReadRefused;
use Phil\Spreadsheet\Exception\WriteFailed;
use Phil\Spreadsheet\Format;
use Phil\Spreadsheet\ReadLimits;
use Phil\Spreadsheet\Sheet;
use Phil\Spreadsheet\Spreadsheets;
use Phil\Spreadsheet\Tests\Support\TemporaryFiles;
use Phil\Spreadsheet\Tests\Support\Workbooks;
use Phil\Spreadsheet\Workbook;
use Phil\Spreadsheet\Xlsx\CellReference;
use Phil\Spreadsheet\Xlsx\XlsxReader;
use Phil\Spreadsheet\Xlsx\XlsxWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CellRange::class)]
#[CoversClass(CellReference::class)]
#[CoversClass(Sheet::class)]
#[CoversClass(XlsxReader::class)]
#[CoversClass(XlsxWriter::class)]
final class MergedCellsTest extends TestCase
{
    use TemporaryFiles;

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function references(): iterable
    {
        yield 'column' => ['A2:A4', 'A2:A4'];
        yield 'absolute' => ['$A$2:$A$4', 'A2:A4'];
        yield 'single cell' => ['b6', 'B6'];
        yield 'same cell twice' => ['B6:B6', 'B6'];
        yield 'corners reversed' => ['C4:A2', 'A2:C4'];
        yield 'last cell' => ['XFD1048576', 'XFD1048576'];
        yield 'last cell of a range' => ['A1:XFD1048576', 'A1:XFD1048576'];
        yield 'column past the sheet' => ['XFE1', null];
        yield 'last column past the sheet' => ['A1:XFE1', null];
        yield 'row past the sheet' => ['A1048577', null];
        yield 'last row past the sheet' => ['A1:A1048577', null];
        yield 'first row past the sheet' => ['A1048577:A1', null];
        yield 'first column past the sheet' => ['XFE1:A1', null];
        yield 'row zero' => ['A0', null];
        yield 'leading zero' => ['A01', null];
        yield 'open range' => ['A1:', null];
        yield 'no row' => ['A:A', null];
        yield 'four letters' => ['AAAA1', null];
        yield 'empty' => ['', null];
        yield 'line break' => ["A1\n", null];
        yield 'leading text' => ['xA1!B2', null];
    }

    #[DataProvider('references')]
    public function testAReferenceNamesARangeInsideTheSheet(string $reference, ?string $range): void
    {
        self::assertSame($range, CellRange::fromReference($reference)?->reference());
    }

    public function testARangeCountsItsRowsFromOneAndItsColumnsFromZero(): void
    {
        $range = CellRange::fromReference('B2:C4');

        self::assertNotNull($range);
        self::assertSame([2, 1, 4, 2], [$range->firstRow, $range->firstColumn, $range->lastRow, $range->lastColumn]);
        self::assertTrue($range->contains(2, 1));
        self::assertTrue($range->contains(4, 2));
        self::assertFalse($range->contains(1, 1));
        self::assertFalse($range->contains(5, 1));
        self::assertFalse($range->contains(2, 0));
        self::assertFalse($range->contains(2, 3));
        self::assertFalse($range->isSingleCell());
        self::assertFalse(new CellRange(1, 0, 1, 1)->isSingleCell());
        self::assertFalse(new CellRange(1, 0, 2, 0)->isSingleCell());
    }

    public function testTwoRangesOverlapWhenTheyShareACell(): void
    {
        $range = new CellRange(2, 1, 4, 2);

        self::assertTrue($range->overlaps(new CellRange(4, 2, 5, 3)));
        self::assertTrue($range->overlaps(new CellRange(1, 0, 2, 1)));
        self::assertTrue($range->overlaps(new CellRange(3, 0, 3, 5)));
        self::assertFalse($range->overlaps(new CellRange(5, 1, 6, 2)));
        self::assertFalse($range->overlaps(new CellRange(1, 1, 1, 2)));
        self::assertFalse($range->overlaps(new CellRange(2, 3, 4, 4)));
        self::assertFalse($range->overlaps(new CellRange(2, 0, 4, 0)));
    }

    /**
     * @return iterable<string, array{int, int, int, int}>
     */
    public static function outsideTheSheet(): iterable
    {
        yield 'row zero' => [0, 0, 1, 0];
        yield 'row past the sheet' => [1, 0, 1_048_577, 0];
        yield 'negative column' => [1, -1, 1, 0];
        yield 'column past the sheet' => [1, 0, 1, 16_384];
        yield 'rows reversed' => [2, 0, 1, 0];
        yield 'columns reversed' => [1, 1, 1, 0];
    }

    #[DataProvider('outsideTheSheet')]
    public function testARangeLiesInsideTheSheet(int $firstRow, int $firstColumn, int $lastRow, int $lastColumn): void
    {
        $this->expectException(InvalidSpreadsheet::class);
        $this->expectExceptionMessageIsOrContains('A range runs from rows 1 to 1048576 and columns 0 to 16383, its last cell after its first.');

        new CellRange($firstRow, $firstColumn, $lastRow, $lastColumn);
    }

    public function testTheCornersOfTheSheetAreInside(): void
    {
        self::assertSame('A1:XFD1048576', new CellRange(1, 0, 1_048_576, 16_383)->reference());
    }

    public function testAMergedBlockIsMoreThanOneCell(): void
    {
        $this->expectException(InvalidSpreadsheet::class);
        $this->expectExceptionMessageIsOrContains('The merged cells B2 are a single cell.');

        new Sheet('Catalogue', [], [], [new CellRange(1, 0, 2, 0), new CellRange(2, 1, 2, 1)]);
    }

    public function testTwoMergedBlocksDoNotOverlap(): void
    {
        $this->expectException(InvalidSpreadsheet::class);
        $this->expectExceptionMessageIsOrContains('The merged cells A2:A4 and A4:B5 overlap.');

        new Sheet('Catalogue', [], [], [new CellRange(1, 3, 1, 4), new CellRange(2, 0, 4, 0), new CellRange(5, 0, 5, 1), new CellRange(4, 0, 5, 1)]);
    }

    public function testTheMergedCellsOfAnXlsxSheetAreReadBackAsWrittenAndTheirValueIsTheTopLeftCell(): void
    {
        $path = $this->path('catalogue.xlsx');
        $sheet = new Sheet('Catalogue', [['Papeterie', 'Crayon'], [null, 'Gomme'], [null, 'Règle'], [null, 'Agrafeuse']], [], [new CellRange(1, 0, 3, 0), new CellRange(5, 0, 5, 1)]);
        new Spreadsheets(temporaryDirectory: $this->folder())->writeFile(new Workbook($sheet, new Sheet('Vide', [])), $path, Format::Xlsx);
        $reader = new XlsxReader();

        self::assertSame(['A1:A3', 'A5:B5'], array_map(static fn (CellRange $range): string => $range->reference(), $reader->mergedCells($path)));
        self::assertSame(['A1:A3', 'A5:B5'], array_map(static fn (CellRange $range): string => $range->reference(), $reader->mergedCells($path, 'Catalogue')));
        self::assertSame([], $reader->mergedCells($path, 'Vide'));
        self::assertSame([1 => ['text:Papeterie', 'text:Crayon'], 2 => ['empty:', 'text:Gomme'], 3 => ['empty:', 'text:Règle'], 4 => ['empty:', 'text:Agrafeuse']], Workbooks::dump($reader->rows($path)));
    }

    public function testAnOdsSheetGetsTheValuesWithoutTheMerge(): void
    {
        $path = $this->path('catalogue.ods');
        $spreadsheets = new Spreadsheets(temporaryDirectory: $this->folder());
        $spreadsheets->writeFile(new Workbook(new Sheet('Catalogue', [['Papeterie', 'Crayon'], [null, 'Gomme']], [], [new CellRange(1, 0, 2, 0)])), $path, Format::Ods);

        self::assertSame([1 => ['text:Papeterie', 'text:Crayon'], 2 => ['empty:', 'text:Gomme']], Workbooks::dump($spreadsheets->reader(Format::Ods)->rows($path)));
    }

    public function testTwoMergedBlocksOneAfterTheOtherDoNotOverlap(): void
    {
        $this->expectException(InvalidSpreadsheet::class);
        $this->expectExceptionMessageIsOrContains('The merged cells A1:B1 and B1:C1 overlap.');

        new Sheet('Catalogue', [], [], [new CellRange(1, 0, 1, 1), new CellRange(1, 1, 1, 2)]);
    }

    public function testAMergedBlockFitsTheRowsOfTheWriter(): void
    {
        $stream = fopen('php://memory', 'w+');
        self::assertIsResource($stream);
        $writer = new XlsxWriter($this->folder(), 3);
        $writer->write(new Workbook(new Sheet('Data', [[1]], [], [new CellRange(2, 0, 3, 0)])), $stream);
        self::assertGreaterThan(0, ftell($stream));

        $this->expectException(WriteFailed::class);
        $this->expectExceptionMessageIsOrContains('The merged cells A3:A4 go past the 3 rows of an XLSX sheet.');

        $writer->write(new Workbook(new Sheet('Data', [[1]], [], [new CellRange(1, 1, 2, 1), new CellRange(3, 0, 4, 0)])), $stream);
    }

    public function testTheMergedCellsOfAHandWrittenSheetAreRead(): void
    {
        $path = $this->zip('book.xlsx', Workbooks::xlsx(
            '<row r="2"><c r="A2" t="inlineStr"><is><t>Papeterie</t></is></c></row></sheetData><mergeCells count="2"><mergeCell ref="A2:A4"/><mergeCell ref="$c$1:$D$1"/></mergeCells><sheetData>',
        ));

        self::assertSame(['A2:A4', 'C1:D1'], array_map(static fn (CellRange $range): string => $range->reference(), new XlsxReader()->mergedCells($path)));
        self::assertSame([], new XlsxReader()->mergedCells($path, 'Second'));
    }

    public function testAMergeOfNoCellsIsRefused(): void
    {
        $path = $this->zip('book.xlsx', Workbooks::xlsx('</sheetData><mergeCells><mergeCell ref="A2:A4"/><mergeCell ref="A:A"/></mergeCells><sheetData>'));

        $this->expectException(ReadRefused::class);
        $this->expectExceptionMessageIsOrContains('merges cells it does not name');

        new XlsxReader()->mergedCells($path);
    }

    public function testTheMergedBlocksAreCountedAgainstTheCellsOfARead(): void
    {
        $path = $this->zip('book.xlsx', Workbooks::xlsx('</sheetData><mergeCells><mergeCell ref="A2:A4"/><mergeCell ref="B2:B4"/><mergeCell ref="C2:C4"/></mergeCells><sheetData>'));

        self::assertCount(3, new XlsxReader(new ReadLimits(maxCells: 3))->mergedCells($path));

        $this->expectException(ReadRefused::class);
        $this->expectExceptionMessageIsOrContains('The number of merged blocks');

        new XlsxReader(new ReadLimits(maxCells: 2))->mergedCells($path);
    }

    public function testTheMergedBlocksHaveALimitOfTheirOwn(): void
    {
        $path = $this->zip('book.xlsx', Workbooks::xlsx('</sheetData><mergeCells><mergeCell ref="A2:A4"/><mergeCell ref="B2:B4"/><mergeCell ref="C2:C4"/></mergeCells><sheetData>'));

        self::assertCount(3, new XlsxReader(new ReadLimits(maxMergedBlocks: 3))->mergedCells($path));

        $this->expectException(ReadRefused::class);
        $this->expectExceptionMessageIsOrContains('The number of merged blocks goes over the limit of 2.');

        new XlsxReader(new ReadLimits(maxMergedBlocks: 2))->mergedCells($path);
    }

    public function testTheMergedCellsOfAMissingSheetAreRefused(): void
    {
        $this->expectException(ReadRefused::class);
        $this->expectExceptionMessageIsOrContains('The workbook has no sheet "Third".');

        new XlsxReader()->mergedCells($this->zip('book.xlsx', Workbooks::xlsx('')), 'Third');
    }
}
