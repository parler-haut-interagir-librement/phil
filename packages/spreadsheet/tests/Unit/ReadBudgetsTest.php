<?php

declare(strict_types=1);

namespace Phil\Spreadsheet\Tests\Unit;

use LogicException;
use Phil\Spreadsheet\Csv\CsvDialect;
use Phil\Spreadsheet\Csv\CsvReader;
use Phil\Spreadsheet\Csv\CsvRecords;
use Phil\Spreadsheet\Exception\ReadRefused;
use Phil\Spreadsheet\Internal\Archive;
use Phil\Spreadsheet\Internal\ByteBudget;
use Phil\Spreadsheet\Internal\SafeXmlReader;
use Phil\Spreadsheet\Ods\OdsReader;
use Phil\Spreadsheet\Ods\OdsTableParser;
use Phil\Spreadsheet\ReadLimits;
use Phil\Spreadsheet\Tests\Support\TemporaryFiles;
use Phil\Spreadsheet\Tests\Support\Workbooks;
use Phil\Spreadsheet\Xlsx\XlsxReader;
use Phil\Spreadsheet\Xlsx\XlsxSheetParser;
use Phil\Spreadsheet\Xlsx\XlsxStyles;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The memory and the work a crafted file may ask for, weighed before they are spent: the bytes of a row, the shared
 * texts as they are read, the styles of a workbook and what it keeps of its sheets, relationships and names.
 */
#[CoversClass(CsvRecords::class)]
#[CoversClass(CsvReader::class)]
#[CoversClass(OdsTableParser::class)]
#[CoversClass(XlsxReader::class)]
#[CoversClass(XlsxSheetParser::class)]
#[CoversClass(XlsxStyles::class)]
#[CoversClass(SafeXmlReader::class)]
#[CoversClass(Archive::class)]
#[CoversClass(ByteBudget::class)]
#[CoversClass(ReadLimits::class)]
final class ReadBudgetsTest extends TestCase
{
    use TemporaryFiles;

    private const string CELLS_OF_ONE_ROW = 'The size of the row 1 goes over the limit of %d.';

    /**
     * @return array<int, list<string>>
     */
    private function csv(string $bytes, ReadLimits $limits): array
    {
        return Workbooks::dump(new CsvReader(limits: $limits)->rows($this->file('book.csv', $bytes)));
    }

    /**
     * @return array<int, list<string>>
     */
    private function ods(string $rows, ReadLimits $limits = new ReadLimits()): array
    {
        $path = $this->zip('book.ods', ['content.xml' => Workbooks::odsContent('<table:table table:name="T">'.$rows.'</table:table>')]);

        return Workbooks::dump(new OdsReader($limits)->rows($path));
    }

    /**
     * @param array<string, string> $extra
     *
     * @return array<int, list<string>>
     */
    private function xlsx(string $sheetData, ReadLimits $limits = new ReadLimits(), array $extra = []): array
    {
        return Workbooks::dump(new XlsxReader($limits)->rows($this->zip('book.xlsx', Workbooks::xlsx($sheetData, $extra))));
    }

    /**
     * @param callable(): mixed $read
     */
    private function refused(callable $read, string $message): void
    {
        try {
            $read();
            self::fail('The file is refused.');
        } catch (ReadRefused $readRefused) {
            self::assertSame($message, $readRefused->getMessage());
        }
    }

    // CSV (P-27): the bytes and the fields of a record are counted as they are read.

    public function testACsvRecordIsRefusedOnceItsBytesGoOverTheRow(): void
    {
        self::assertSame([1 => ['text:abcde', 'text:fghij'], 2 => ['text:k']], $this->csv("abcde,fghij\nk", new ReadLimits(maxRowBytes: 10)));

        $this->refused(fn (): array => $this->csv("abcde,fghijk\n", new ReadLimits(maxRowBytes: 10)), 'The size of the record 1 goes over the limit of 10.');
        $this->refused(fn (): array => $this->csv("a\n\"abcd\"\"e\",fghij\n", new ReadLimits(maxRowBytes: 10)), 'The size of the record 2 goes over the limit of 10.');

        self::assertSame([1 => ['text:a"b']], $this->csv('a"b', new ReadLimits(maxRowBytes: 3)));

        $this->refused(fn (): array => $this->csv('a"b', new ReadLimits(maxRowBytes: 2)), 'The size of the record 1 goes over the limit of 2.');
        $this->refused(fn (): array => $this->csv("a,b,c,d\n", new ReadLimits(maxColumns: 3, maxRowBytes: 3)), 'The size of the record 1 goes over the limit of 3.');
    }

    public function testAQuotedFieldOnSeveralLinesIsOneFieldOfItsRecord(): void
    {
        self::assertSame([1 => ["text:ab\r\ncd", 'text:e'], 2 => ['text:f']], $this->csv("\"ab\r\ncd\",e\nf", new ReadLimits(maxRowBytes: 7)));

        $this->refused(fn (): array => $this->csv("\"ab\r\ncd\",ef\n", new ReadLimits(maxRowBytes: 7)), 'The size of the record 1 goes over the limit of 7.');
    }

    public function testTheFieldsOfACsvRecordStopAtTheColumns(): void
    {
        self::assertSame([1 => ['empty:', 'empty:', 'text:c']], $this->csv(',,c', new ReadLimits(maxColumns: 3)));
        self::assertSame([1 => ['empty:', 'empty:', 'text:c']], $this->csv(",,c\n", new ReadLimits(maxColumns: 3)));
        self::assertSame([1 => ['text:a', 'text:"b"', 'text:c']], $this->csv("a,\"\"\"b\"\"\",c\n", new ReadLimits(maxColumns: 3)));

        foreach ([',,,', ",,,\n", ",,\"\",\n", "a,b,c,d\n"] as $bytes) {
            $this->refused(fn (): array => $this->csv($bytes, new ReadLimits(maxColumns: 3)), 'The number of cells of the record 1 goes over the limit of 3.');
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function csvFiles(): iterable
    {
        yield 'line endings' => ["a,b\r\nc\nd\r\r\ne\r"];
        yield 'blank lines' => ["\n\r\n \n\r\r\n\"\"\n,\n"];
        yield 'enclosures' => ["\"a,b\",\"c\"\"d\"\"\",\"e\nf\"\r\n"];
        yield 'text after the enclosure' => ["\"a\" \"b\",\"c\"d,\"e\"\r,\"f\"\r\r\n"];
        // A field in quotes over two lines: the record is read field by field.
        yield 'text after the enclosure, over lines' => ["\"a\" \"b\",\"c\"d,\"e\"\r,\"f\"\r\r,\"g\nh\"\n"];
        yield 'spaces before the enclosure, over lines' => [" \t\"a\" , \"b\",c \"d\", e\",\"g\nh\"\n"];
        yield 'carriage returns, over lines' => ["\ra\r\rb\r,\"\r\"\r,c\r\r,\"g\nh\"\r\r"];
        yield 'spaces before the enclosure' => [" \t\"a\" , \"b\",c \"d\", e\"\n"];
        yield 'carriage returns' => ["\ra\r\rb\r,\"\r\"\r,c\r\r"];
        yield 'carriage returns alone' => ["\r,\r\r\n\r\r"];
        yield 'carriage returns inside the enclosure' => ["\"a\r\"\n\"b\r\"\r\n\"c\r\""];
        yield 'an enclosure left open' => ["a,\"b\r\nc"];
        yield 'an enclosure doubled at the end' => ['"ab""'];
        yield 'a field over a chunk' => [str_repeat('a', 65_535)."\r\n\"".str_repeat('b', 65_534)."\"\"c\",d\n"];
        yield 'an enclosure at the end of a chunk' => [str_repeat('a', 65_533).",\"b\"\",\"c\"\n"];
        yield 'a carriage return at the end of a chunk' => [str_repeat('a', 65_535)."\r\nb"];
    }

    #[DataProvider('csvFiles')]
    public function testTheRecordsOfACsvFileAreThoseOfFgetcsv(string $bytes): void
    {
        // The slash, the bar and the dollar are special to a pattern: a warning would mean one went into it unquoted.
        set_error_handler(static fn (int $level, string $message): never => throw new LogicException($message));

        try {
            foreach ([new CsvDialect(), new CsvDialect("\t", "'"), new CsvDialect('/', '|'), new CsvDialect(' ', '/'), new CsvDialect(',', '$')] as $dialect) {
                $this->assertSameRecordsAsFgetcsv($bytes, $dialect);
            }
        } finally {
            restore_error_handler();
        }
    }

    private function assertSameRecordsAsFgetcsv(string $bytes, CsvDialect $dialect): void
    {
        $bytes = strtr($bytes, [',' => $dialect->delimiter, '"' => $dialect->enclosure]);
        $expected = [];
        $stream = $this->stream($bytes);

        while (false !== ($fields = fgetcsv($stream, null, $dialect->delimiter, $dialect->enclosure, ''))) {
            $expected[] = [null] === $fields ? [] : $fields;
        }

        $records = new CsvRecords($this->stream($bytes), $dialect, new ReadLimits());
        $read = [];

        while (null !== ($fields = $records->next(\count($read) + 1))) {
            $read[] = $fields;
        }

        self::assertSame($expected, $read);
    }

    /**
     * @return resource
     */
    private function stream(string $bytes): mixed
    {
        $stream = fopen('php://memory', 'w+');
        self::assertNotFalse($stream);
        fwrite($stream, $bytes);
        rewind($stream);

        return $stream;
    }

    // ODS (P-26): the text of a cell is weighed against what its row has left before it grows.

    private function odsCell(string $content, string $attributes = 'office:value-type="string"'): string
    {
        return '<table:table-cell '.$attributes.'>'.$content.'</table:table-cell>';
    }

    public function testRunsOfSpacesPastTheBytesOfARowAreRefusedBeforeTheyAreMade(): void
    {
        $runs = str_repeat('<text:s text:c="32767"/>', 2_049);

        $this->refused(fn (): array => $this->ods('<table:table-row>'.$this->odsCell('<text:p>'.$runs.'</text:p>').'</table:table-row>'), \sprintf(self::CELLS_OF_ONE_ROW, 64 * 1024 * 1024));
    }

    public function testTheTextOfACellIsWeighedPieceByPiece(): void
    {
        $limits = new ReadLimits(maxRowBytes: 6);

        self::assertSame([1 => ["text:ab  \n\t"]], $this->ods('<table:table-row>'.$this->odsCell('<text:p>ab<text:s text:c="2"/></text:p><text:p><text:tab/></text:p>').'</table:table-row>', $limits));
        self::assertSame([1 => ["text:a\nb\nc"]], $this->ods('<table:table-row>'.$this->odsCell('<text:p>a<text:line-break/>b</text:p><text:p>c</text:p>').'</table:table-row>', new ReadLimits(maxRowBytes: 5)));

        foreach ([
            '<text:p>ab<text:s text:c="5"/></text:p>',
            '<text:p>abcdef</text:p><text:p/>',
            '<text:p>abcdef<text:tab/></text:p>',
            '<text:p>abcdef<text:line-break/></text:p>',
            '<text:p>abc<text:s text:c="3"/>d</text:p>',
        ] as $content) {
            $this->refused(fn (): array => $this->ods('<table:table-row>'.$this->odsCell($content).'</table:table-row>', $limits), \sprintf(self::CELLS_OF_ONE_ROW, 6));
        }
    }

    public function testATextPastTheBytesOfItsRowIsRefusedBeforeTheRestOfTheCellIsRead(): void
    {
        $limits = new ReadLimits(maxRowBytes: 6);
        // Each cell below is never closed, which would refuse it as malformed once read whole; the comment keeps the
        // error out of the chunk libxml parses ahead of the node it gives.
        $row = fn (string $cells): string => '<table:table-row>'.$this->odsCell('<text:p>abc</text:p>').$cells.'<!----><!--'.str_repeat('x', 600).'--><broken';

        foreach ([
            '<table:table-cell office:value-type="string"><text:p>a<text:s text:c="3"/>',
            '<table:table-cell office:value-type="string"><text:p>a</text:p><text:p>bc',
        ] as $cell) {
            $this->refused(fn (): array => $this->ods($row($cell)), 'The part "content.xml" is not well formed.');
            $this->refused(fn (): array => $this->ods($row($cell), $limits), \sprintf(self::CELLS_OF_ONE_ROW, 6));
        }
    }

    public function testTheCellsOfARowShareItsBytesAndARepeatedCellCountsEachTime(): void
    {
        $limits = new ReadLimits(maxRowBytes: 6);
        $row = static fn (string $cells): string => '<table:table-row>'.$cells.'</table:table-row>';

        self::assertSame([1 => ['text:abc', 'text:abc'], 2 => ['text:abcdef']], $this->ods($row($this->odsCell('<text:p>abc</text:p>', 'office:value-type="string" table:number-columns-repeated="2"')).$row($this->odsCell('<text:p>abcdef</text:p>')), $limits));
        self::assertSame([1 => ['text:abc', 'text:def']], $this->ods($row($this->odsCell('<text:p>abc</text:p>').$this->odsCell('<text:p>def</text:p>')), $limits));

        $this->refused(fn (): array => $this->ods($row($this->odsCell('<text:p>ab</text:p>', 'office:value-type="string" table:number-columns-repeated="4"')), $limits), \sprintf(self::CELLS_OF_ONE_ROW, 6));
        $this->refused(fn (): array => $this->ods($row($this->odsCell('<text:p>abc</text:p>').$this->odsCell('<text:p>defg</text:p>')), $limits), \sprintf(self::CELLS_OF_ONE_ROW, 6));
        $this->refused(fn (): array => $this->ods($row($this->odsCell('<text:p>abc</text:p>').$this->odsCell('', 'office:value-type="string" office:string-value="defg"')), $limits), \sprintf(self::CELLS_OF_ONE_ROW, 6));
        $this->refused(fn (): array => $this->ods($row($this->odsCell('<text:p>a</text:p>')).$row($this->odsCell('<text:p>abc</text:p>').$this->odsCell('<text:p>defg</text:p>')), $limits), 'The size of the row 2 goes over the limit of 6.');
    }

    // XLSX (P-75): the shared texts are weighed fragment by fragment, before the rest of the part is read: each text
    // below is never closed, which would refuse it as malformed once read whole.

    public function testASharedTextIsRefusedAtItsFirstFragmentOverTheBudget(): void
    {
        $strings = '<?xml version="1.0"?><sst xmlns="'.Workbooks::MAIN.'"><si><t>abcdefghijk<!---->l</t><broken';

        $this->refused(fn (): array => $this->xlsx('', new ReadLimits(maxSharedStringsBytes: 10), ['xl/sharedStrings.xml' => $strings]), 'The memory of the shared texts goes over the limit of 10.');
        $this->refused(fn (): array => $this->xlsx('', new ReadLimits(maxSharedStringsBytes: 45), ['xl/sharedStrings.xml' => '<?xml version="1.0"?><sst xmlns="'.Workbooks::MAIN.'"><si><t>abc</t></si><si><t>abcdefghijk<!---->l</t><broken']), 'The memory of the shared texts goes over the limit of 45.');
        $this->refused(fn (): array => $this->xlsx('', new ReadLimits(maxSharedStringsBytes: 10), ['xl/sharedStrings.xml' => '<?xml version="1.0"?><sst xmlns="'.Workbooks::MAIN.'"><si><r><t>abcdef</t></r><r><t>ghijk</t></r><broken']), 'The memory of the shared texts goes over the limit of 10.');
    }

    public function testSharedTextsWithinTheirBudgetAreRead(): void
    {
        $strings = '<?xml version="1.0"?><sst xmlns="'.Workbooks::MAIN.'"><si><t>abcd</t></si><si><r><t>ef</t></r><r><t>gh</t></r></si></sst>';

        self::assertSame([1 => ['text:abcd', 'text:efgh']], $this->xlsx('<row r="1"><c t="s"><v>0</v></c><c t="s"><v>1</v></c></row>', new ReadLimits(maxSharedStringsBytes: 72), ['xl/sharedStrings.xml' => $strings]));

        $strings = '<?xml version="1.0"?><sst xmlns="'.Workbooks::MAIN.'"><t>no</t><si><x>no</x><t>a</t></si></sst>';
        self::assertSame([1 => ['text:a']], $this->xlsx('<row r="1"><c t="s"><v>0</v></c></row>', extra: ['xl/sharedStrings.xml' => $strings]), 'Only a text inside a shared text is part of it.');
    }

    // XLSX (P-74): the formats and styles are bounded, each format classified once.

    public function testTheFormatsAndStylesOfAWorkbookAreBounded(): void
    {
        // The styles of Workbooks::xlsx(): two number formats and five cell formats; the cell style formats do not count.
        self::assertSame([1 => ['date:2026-11-21T00:00:00.000+00:00']], $this->xlsx('<row r="1"><c s="3"><v>46347</v></c></row>', new ReadLimits(maxStyles: 7)));

        $this->refused(fn (): array => $this->xlsx('', new ReadLimits(maxStyles: 6)), 'The number of number formats and cell styles goes over the limit of 6.');
    }

    public function testANumberFormatLongerThanExcelWritesIsRefused(): void
    {
        $styles = static fn (int $bytes): string => '<?xml version="1.0"?><styleSheet xmlns="'.Workbooks::MAIN.'"><numFmts><numFmt numFmtId="164" formatCode="dd/mm/yyyy&quot;'.str_repeat('x', $bytes - 12).'&quot;"/></numFmts><cellXfs><xf numFmtId="164"/><xf numFmtId="0"/><xf numFmtId="0"/></cellXfs></styleSheet>';

        self::assertSame([1 => ['date:2026-11-21T00:00:00.000+00:00', 'number:46347']], $this->xlsx('<row r="1"><c><v>46347</v></c><c s="1"><v>46347</v></c></row>', extra: ['xl/styles.xml' => $styles(1_024)]));

        $this->refused(fn (): array => $this->xlsx('', extra: ['xl/styles.xml' => $styles(1_025)]), 'The part "xl/styles.xml" has a number format longer than 1024 bytes.');
    }

    // XLSX (P-80): what a read keeps of the workbook is bounded, and what it does not need is not kept.

    public function testTheSheetsRelationshipsAndNamesOfAWorkbookShareTheirMemory(): void
    {
        $path = $this->zip('book.xlsx', Workbooks::xlsx(''));

        // Each kept entry costs its bytes and 32: the officeDocument relationship (4 + 14 + 15), the two sheets (5 + 4,
        // 6 + 4), the two worksheets (4 + 9 + 24, twice), the shared texts (4 + 13 + 20) and the styles (4 + 6 + 13).
        self::assertSame(['First', 'Second'], new XlsxReader(new ReadLimits(maxMetadataBytes: 410))->sheetNames($path));

        $this->refused(static fn (): array => new XlsxReader(new ReadLimits(maxMetadataBytes: 409))->sheetNames($path), 'The memory of the sheets, relationships and names of the workbook goes over the limit of 409.');
    }

    public function testTheNamesOfAWorkbookAreWeighedWithTheirReference(): void
    {
        $workbook = '<?xml version="1.0"?><workbook xmlns="'.Workbooks::MAIN.'" xmlns:r="'.Workbooks::RELATIONSHIPS.'"><sheets><sheet name="First" sheetId="1" r:id="rId1"/><sheet name="Second" sheetId="2" r:id="rId2"/></sheets>'
            .'<definedNames><definedName name="Name" localSheetId="1">First!$A$1<!---->:$B$2</definedName></definedNames></workbook>';
        $path = $this->zip('book.xlsx', Workbooks::xlsx('', ['xl/workbook.xml' => $workbook]));

        // The name costs 4 + 1 and 32, its reference 15 and 32, on top of the 410 bytes of the workbook; it is read after
        // the officeDocument relationship and the sheets, 148 bytes, and before the relationships of the workbook.
        $names = new XlsxReader(new ReadLimits(maxMetadataBytes: 410 + 84))->definedNames($path);
        self::assertSame('First!$A$1:$B$2', $names->find('Name', 'Second')?->reference);

        foreach (['the name' => 148 + 36, 'the reference read' => 148 + 37 + 14, 'the reference kept' => 148 + 37 + 46, 'the workbook' => 410 + 83] as $what => $bytes) {
            try {
                new XlsxReader(new ReadLimits(maxMetadataBytes: $bytes))->definedNames($path);
                self::fail('The workbook is refused at '.$what.'.');
            } catch (ReadRefused $readRefused) {
                self::assertSame('The memory of the sheets, relationships and names of the workbook goes over the limit of '.$bytes.'.', $readRefused->getMessage(), $what);
            }
        }
    }

    public function testTheRowsAndTheSheetsOfAWorkbookDoNotReadItsNames(): void
    {
        $workbook = '<?xml version="1.0"?><workbook xmlns="'.Workbooks::MAIN.'" xmlns:r="'.Workbooks::RELATIONSHIPS.'"><sheets><sheet name="First" sheetId="1" r:id="rId1"/></sheets>'
            .'<definedNames><definedName name="A" localSheetId="9">'.str_repeat('x', 1_000).'</definedName><definedName name="B">Z1</definedName></definedNames></workbook>';
        $path = $this->zip('book.xlsx', Workbooks::xlsx('<row r="1"><c t="inlineStr"><is><t>a</t></is></c></row>', ['xl/workbook.xml' => $workbook]));
        $reader = new XlsxReader(new ReadLimits(maxDefinedNames: 1, maxMetadataBytes: 500));

        self::assertSame(['First'], $reader->sheetNames($path));
        self::assertSame([1 => ['text:a']], Workbooks::dump($reader->rows($path)));
        self::assertSame([], $reader->mergedCells($path));
    }

    public function testTheSheetsOfAWorkbookAreNoMoreThanTheEntriesOfItsArchive(): void
    {
        $sheets = static fn (int $count): string => implode('', array_map(static fn (int $index): string => '<sheet name="S'.$index.'" sheetId="'.$index.'" r:id="rId1"/>', range(1, $count)));
        $workbook = static fn (int $count): string => '<?xml version="1.0"?><workbook xmlns="'.Workbooks::MAIN.'" xmlns:r="'.Workbooks::RELATIONSHIPS.'"><sheets>'.$sheets($count).'</sheets></workbook>';

        self::assertCount(7, new XlsxReader(new ReadLimits(maxEntries: 7))->sheetNames($this->zip('seven.xlsx', Workbooks::xlsx('', ['xl/workbook.xml' => $workbook(7)]))));

        $this->refused(fn (): array => new XlsxReader(new ReadLimits(maxEntries: 7))->sheetNames($this->zip('eight.xlsx', Workbooks::xlsx('', ['xl/workbook.xml' => $workbook(8)]))), 'The number of sheets goes over the limit of 7.');
    }

    public function testOnlyTheRelationshipsAReadNeedsAreKeptAndCounted(): void
    {
        $relationships = static fn (string $more): string => '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="'.Workbooks::RELATIONSHIPS.'/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="'.Workbooks::RELATIONSHIPS.'/worksheet" Target="worksheets/sheet2.xml"/>'
            .$more.'</Relationships>';
        $theme = str_repeat('<Relationship Id="rId9" Type="'.Workbooks::RELATIONSHIPS.'/theme" Target="theme/theme1.xml"/>', 20);
        $worksheets = implode('', array_map(static fn (int $index): string => '<Relationship Id="rId'.(10 + $index).'" Type="'.Workbooks::RELATIONSHIPS.'/worksheet" Target="worksheets/sheet1.xml"/>', range(1, 6)));
        $limits = new ReadLimits(maxEntries: 7);

        self::assertSame(['First', 'Second'], new XlsxReader($limits)->sheetNames($this->zip('themes.xlsx', Workbooks::xlsx('', ['xl/_rels/workbook.xml.rels' => $relationships($theme.str_repeat('<Relationship Id="rId8" Type="'.Workbooks::RELATIONSHIPS.'/worksheet" Target="a.xml"/>', 5))]))));
        self::assertSame(['First', 'Second'], new XlsxReader($limits)->sheetNames($this->zip('seven.xlsx', Workbooks::xlsx('', ['xl/_rels/workbook.xml.rels' => $relationships(substr($worksheets, 0, (int) strrpos($worksheets, '<Relationship')))]))));

        $this->refused(fn (): array => new XlsxReader($limits)->sheetNames($this->zip('eight.xlsx', Workbooks::xlsx('', ['xl/_rels/workbook.xml.rels' => $relationships($worksheets)]))), 'The number of relationships of the part "xl/_rels/workbook.xml.rels" goes over the limit of 7.');
    }

    public function testASheetOfAnotherKindKeepsItsRelationship(): void
    {
        $workbook = '<?xml version="1.0"?><workbook xmlns="'.Workbooks::MAIN.'" xmlns:r="'.Workbooks::RELATIONSHIPS.'"><sheets><sheet name="Chart" sheetId="1" r:id="rId7"/><sheet name="First" sheetId="2" r:id="rId1"/></sheets></workbook>';
        $relationships = '<?xml version="1.0"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId7" Type="'.Workbooks::RELATIONSHIPS.'/chartsheet" Target="chartsheets/sheet1.xml"/>'
            .'<Relationship Id="rId1" Type="'.Workbooks::RELATIONSHIPS.'/worksheet" Target="worksheets/sheet1.xml"/></Relationships>';

        self::assertSame(['First'], new XlsxReader()->sheetNames($this->zip('book.xlsx', Workbooks::xlsx('', ['xl/workbook.xml' => $workbook, 'xl/_rels/workbook.xml.rels' => $relationships]))));
    }

    // XLSX: the text of a row's values and inline texts shares the bytes of the row too.

    public function testTheValuesAndInlineTextsOfARowShareItsBytes(): void
    {
        $limits = new ReadLimits(maxRowBytes: 6);

        self::assertSame([1 => ['text:abc', 'number:123'], 2 => ['text:abcdef']], $this->xlsx('<row r="1"> <c t="inlineStr"><is><t>abc</t></is></c> <c><v>123</v></c> </row><row r="2"><c t="inlineStr"><is><t>abcdef</t></is></c></row>', $limits));

        $this->refused(fn (): array => $this->xlsx('<row r="1"><c t="inlineStr"><is><t>abc</t></is></c><c><v>1234</v></c></row>', $limits), \sprintf(self::CELLS_OF_ONE_ROW, 6));
        $this->refused(fn (): array => $this->xlsx('<row r="1"><c t="inlineStr"><is><t>abc</t><t>defg</t></is></c></row>', $limits), \sprintf(self::CELLS_OF_ONE_ROW, 6));
    }
}
