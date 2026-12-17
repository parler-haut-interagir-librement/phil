<?php

declare(strict_types=1);

namespace Phil\Spreadsheet\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use Phil\Spreadsheet\Cell;
use Phil\Spreadsheet\CellType;
use Phil\Spreadsheet\Csv\CsvWriter;
use Phil\Spreadsheet\Format;
use Phil\Spreadsheet\Internal\Values;
use Phil\Spreadsheet\Ods\OdsReader;
use Phil\Spreadsheet\Ods\OdsTableParser;
use Phil\Spreadsheet\Ods\OdsWriter;
use Phil\Spreadsheet\Sheet;
use Phil\Spreadsheet\Spreadsheets;
use Phil\Spreadsheet\Tests\Support\TemporaryFiles;
use Phil\Spreadsheet\Tests\Support\Workbooks;
use Phil\Spreadsheet\Workbook;
use Phil\Spreadsheet\Xlsx\ExcelDate;
use Phil\Spreadsheet\Xlsx\NumberFormats;
use Phil\Spreadsheet\Xlsx\XlsxReader;
use Phil\Spreadsheet\Xlsx\XlsxSheetParser;
use Phil\Spreadsheet\Xlsx\XlsxStyles;
use Phil\Spreadsheet\Xlsx\XlsxWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Cell::class)]
#[CoversClass(Values::class)]
#[CoversClass(ExcelDate::class)]
#[CoversClass(NumberFormats::class)]
#[CoversClass(XlsxStyles::class)]
#[CoversClass(XlsxSheetParser::class)]
#[CoversClass(XlsxReader::class)]
#[CoversClass(XlsxWriter::class)]
#[CoversClass(OdsTableParser::class)]
#[CoversClass(OdsReader::class)]
#[CoversClass(OdsWriter::class)]
#[CoversClass(CsvWriter::class)]
final class TimeOfDayTest extends TestCase
{
    use TemporaryFiles;

    public function testATimeOfDayKeepsTheWallClockTimeAndDropsTheDayAndTheZone(): void
    {
        $cell = Cell::time(new DateTimeImmutable('2026-12-11 15:00:00.250', new DateTimeZone('America/Toronto')));

        self::assertSame(CellType::Time, $cell->type);
        self::assertInstanceOf(DateTimeImmutable::class, $cell->value);
        self::assertSame('1970-01-01 15:00:00.250000 +00:00', $cell->value->format('Y-m-d H:i:s.u P'));
    }

    public function testATimeOfDayIsTheFractionOfADayItWrites(): void
    {
        self::assertSame(0.625, ExcelDate::fraction(new DateTimeImmutable('2026-12-11 15:00')));
        self::assertSame(0, ExcelDate::fraction(new DateTimeImmutable('2026-12-11 00:00')));
        self::assertSame(0.5 / 86400, ExcelDate::fraction(new DateTimeImmutable('2026-12-11 00:00:00.5')));
        self::assertSame(1 / 86400, ExcelDate::fraction(new DateTimeImmutable('2026-12-11 00:00:01')));
        self::assertSame(60 / 86400, ExcelDate::fraction(new DateTimeImmutable('2026-12-11 00:01')));
        self::assertSame(3600 / 86400, ExcelDate::fraction(new DateTimeImmutable('2026-12-11 01:00')));
        self::assertSame(0.625, ExcelDate::fraction(new DateTimeImmutable('1960-05-01 15:00', new DateTimeZone('America/Toronto'))));
    }

    /**
     * @return iterable<string, array{float, string|null}>
     */
    public static function serials(): iterable
    {
        yield 'three in the afternoon' => [0.625, '15:00:00.000000'];
        yield 'whatever its day' => [46000.625, '15:00:00.000000'];
        yield 'past the days a spreadsheet writes' => [2_958_466.5, '12:00:00.000000'];
        yield 'midnight' => [0.0, '00:00:00.000000'];
        yield 'a millisecond' => [1 / 86_400_000, '00:00:00.001000'];
        yield 'rounded to the millisecond' => [0.0000000173, '00:00:00.001000'];
        yield 'last millisecond' => [1 - 1 / 86_400_000, '23:59:59.999000'];
        yield 'rounded up to midnight' => [0.99999999999, '00:00:00.000000'];
        yield 'negative' => [-0.25, null];
    }

    #[DataProvider('serials')]
    public function testASerialNumberGivesItsTimeOfDay(float $serial, ?string $time): void
    {
        self::assertSame($time, ExcelDate::time($serial)?->format('H:i:s.u'));
        self::assertSame(null === $time ? null : '1970-01-01', ExcelDate::time($serial)?->format('Y-m-d'));
    }

    public function testAnXlsxCellUnderATimeFormatIsATimeOfDayAndTheSameNumberElsewhereStaysANumber(): void
    {
        $styles = '<?xml version="1.0"?><styleSheet xmlns="'.Workbooks::MAIN.'"><numFmts><numFmt numFmtId="164" formatCode="hh:mm"/><numFmt numFmtId="165" formatCode="[h]:mm"/></numFmts>'
            .'<cellXfs><xf numFmtId="0"/><xf numFmtId="164"/><xf numFmtId="165"/><xf numFmtId="20"/></cellXfs></styleSheet>';
        $path = $this->zip('delivery.xlsx', Workbooks::xlsx(
            '<row r="1"><c r="A1" s="1"><v>0.625</v></c><c r="B1"><v>0.625</v></c><c r="C1" s="1"><v>0</v></c><c r="D1" s="1"/><c r="E1" s="2"><v>1.5</v></c><c r="F1" s="3"><v>-0.5</v></c><c r="G1" s="3"><v>45000.75</v></c><c r="H1" s="1"><v>2958466.5</v></c></row>',
            ['xl/styles.xml' => $styles],
        ));

        self::assertSame([1 => [
            'time:1970-01-01T15:00:00.000+00:00',
            'number:0.625',
            'time:1970-01-01T00:00:00.000+00:00',
            'empty:',
            'number:1.5',
            'number:-0.5',
            'time:1970-01-01T18:00:00.000+00:00',
            'time:1970-01-01T12:00:00.000+00:00',
        ]], Workbooks::dump(new XlsxReader()->rows($path)));
    }

    /**
     * @return iterable<string, array{Format}>
     */
    public static function formats(): iterable
    {
        yield 'xlsx' => [Format::Xlsx];
        yield 'ods' => [Format::Ods];
    }

    #[DataProvider('formats')]
    public function testATimeOfDayIsReadBackAsWritten(Format $format): void
    {
        $path = $this->path('times.'.$format->value);
        $spreadsheets = new Spreadsheets(temporaryDirectory: $this->folder());
        $spreadsheets->writeFile(new Workbook(new Sheet('Livraison', [[
            Cell::time(new DateTimeImmutable('15:00')),
            Cell::time(new DateTimeImmutable('00:00')),
            Cell::time(new DateTimeImmutable('23:59:59.5')),
            0.625,
        ]])), $path, $format);

        self::assertSame([1 => [
            'time:1970-01-01T15:00:00.000+00:00',
            'time:1970-01-01T00:00:00.000+00:00',
            'time:1970-01-01T23:59:59.500+00:00',
            'number:0.625',
        ]], Workbooks::dump($spreadsheets->reader($format)->rows($path)));
    }

    public function testATimeOfDayIsWrittenToEachFormat(): void
    {
        $time = Cell::time(new DateTimeImmutable('15:04:05.25'));

        self::assertSame('15:04:05.25', CsvWriter::text($time));
        self::assertSame('00:00:00', CsvWriter::text(Cell::time(new DateTimeImmutable('00:00'))));
        self::assertSame('15:04:05', Values::time(new DateTimeImmutable('15:04:05')));
        self::assertSame('PT15H04M05.25S', Values::duration(new DateTimeImmutable('15:04:05.25')));
        self::assertSame('PT00H00M00S', Values::duration(new DateTimeImmutable('00:00')));
    }

    /**
     * @return iterable<string, array{string, string|null}>
     */
    public static function durations(): iterable
    {
        yield 'hours minutes seconds' => ['PT15H00M00S', '15:00:00.000000'];
        yield 'hours alone' => ['PT01H', '01:00:00.000000'];
        yield 'minutes alone' => ['PT90M', '01:30:00.000000'];
        yield 'seconds alone' => ['PT0S', '00:00:00.000000'];
        yield 'fraction' => ['PT1H30M15.25S', '01:30:15.250000'];
        yield 'comma' => ['PT1,5S', '00:00:01.500000'];
        yield 'fraction past microseconds' => ['PT0.1234567S', '00:00:00.123456'];
        yield 'empty days' => ['P0Y0M0DT14H30M00S', '14:30:00.000000'];
        yield 'last second' => ['PT23H59M59S', '23:59:59.000000'];
        yield 'a day' => ['PT24H', null];
        yield 'a day of seconds' => ['PT86400S', null];
        yield 'days' => ['P1DT1H', null];
        yield 'negative' => ['-PT1H', null];
        yield 'nothing after T' => ['PT', null];
        yield 'no T' => ['P1H', null];
        yield 'trailing text' => ['PT1Hx', null];
        yield 'leading text' => ['xPT1H', null];
        yield 'line break' => ["PT1H\n", null];
        yield 'clock' => ['15:00', null];
    }

    #[DataProvider('durations')]
    public function testAnOdsDurationIsATimeOfDayUnderADay(string $duration, ?string $time): void
    {
        $cell = Values::timeOfDuration($duration);

        self::assertSame(null === $time ? null : CellType::Time, $cell?->type);
        self::assertSame($time, $cell?->value instanceof DateTimeImmutable ? $cell->value->format('H:i:s.u') : null);
    }
}
