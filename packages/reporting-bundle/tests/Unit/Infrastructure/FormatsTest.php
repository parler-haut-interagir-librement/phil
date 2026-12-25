<?php

declare(strict_types=1);

namespace Phil\ReportingBundle\Tests\Unit\Infrastructure;

use Phil\ReportingBundle\Application\Contract\ReportFormat;
use Phil\ReportingBundle\Application\Report\ReportStream;
use Phil\ReportingBundle\Infrastructure\Format\CsvFormat;
use Phil\ReportingBundle\Infrastructure\Format\DelimitedWriter;
use Phil\ReportingBundle\Infrastructure\Format\JsonFormat;
use Phil\ReportingBundle\Infrastructure\Format\TsvFormat;
use Phil\ReportingBundle\Tests\Unit\Fixture\CountingStream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CsvFormat::class)]
#[CoversClass(TsvFormat::class)]
#[CoversClass(JsonFormat::class)]
#[CoversClass(DelimitedWriter::class)]
final class FormatsTest extends TestCase
{
    private const array ROWS = [
        ['=1+1', 1, 2.5, true, null],
        ['+33', -4, 0.0, false, ''],
        ['-x', 0, 1.0E-7, true, "@me\tyou"],
        ["\tx", 7, 3.0, false, "\rx"],
        ['a "b", c', 8, 4.0, false, "two\nlines"],
        ['é', 9, 5.0, false, 'plain'],
    ];

    public function testCsv(): void
    {
        $format = new CsvFormat();

        self::assertSame(['csv', 'text/csv; charset=UTF-8', 'csv'], [CsvFormat::key(), $format->mediaType(), $format->extension()]);
        self::assertSame(
            "Name,Count,Ratio,Paid,Note\r\n"
            ."'=1+1,1,2.5,true,\r\n"
            ."'+33,-4,0,false,\r\n"
            ."'-x,0,1.0E-7,true,\"'@me\tyou\"\r\n"
            ."\"'\tx\",7,3,false,\"'\rx\"\r\n"
            ."\"a \"\"b\"\", c\",8,4,false,\"two\nlines\"\r\n"
            ."é,9,5,false,plain\r\n",
            $this->write($format),
        );
    }

    public function testTsv(): void
    {
        $format = new TsvFormat();

        self::assertSame(['tsv', 'text/tab-separated-values; charset=UTF-8', 'tsv'], [TsvFormat::key(), $format->mediaType(), $format->extension()]);
        self::assertSame("Name\tCount\tRatio\tPaid\tNote\r\n'=1+1\t1\t2.5\ttrue\t\r\n", explode("'+33", $this->write($format))[0]);
    }

    public function testJson(): void
    {
        $format = new JsonFormat();

        self::assertSame(['json', 'application/json', 'json'], [JsonFormat::key(), $format->mediaType(), $format->extension()]);
        self::assertSame(
            "[\n"
            .'{"Name":"=1+1","Count":1,"Ratio":2.5,"Paid":true,"Note":null},'."\n"
            .'{"Name":"+33","Count":-4,"Ratio":0.0,"Paid":false,"Note":""},'."\n"
            .'{"Name":"-x","Count":0,"Ratio":1.0e-7,"Paid":true,"Note":"@me\tyou"},'."\n"
            .'{"Name":"\tx","Count":7,"Ratio":3.0,"Paid":false,"Note":"\rx"},'."\n"
            .'{"Name":"a \"b\", c","Count":8,"Ratio":4.0,"Paid":false,"Note":"two\nlines"},'."\n"
            .'{"Name":"é","Count":9,"Ratio":5.0,"Paid":false,"Note":"plain"}'."\n"
            ."]\n",
            $this->write($format),
        );
        self::assertSame("[]\n", $this->write($format, []));
        self::assertSame("[\n{\"a/b\":\"c/d\"}\n]\n", $this->write($format, [['c/d']], ['a/b']));
    }

    public function testEveryFormulaStartIsNeutralInCsv(): void
    {
        foreach (["\n", "\u{FF1D}", "\u{FF0B}", "\u{FF0D}", "\u{FF20}"] as $start) {
            self::assertStringContainsString("'".$start.'1', $this->write(new CsvFormat(), [[$start.'1']], ['a']));
        }

        self::assertSame("a\r\n\u{FF1C}1\r\n", $this->write(new CsvFormat(), [["\u{FF1C}1"]], ['a']));
        self::assertSame("a\r\na\u{FF1D}1\r\n", $this->write(new CsvFormat(), [["a\u{FF1D}1"]], ['a']));
    }

    public function testJsonGathersTheRowsInWritesOfEightKibibytes(): void
    {
        $rows = [];
        $expected = [];

        for ($i = 0; $i < 2_000; ++$i) {
            $rows[] = ['row '.$i, $i];
            $expected[] = \sprintf('{"Name":"row %d","Count":%d}', $i, $i);
        }

        $stream = ReportStream::of(CountingStream::open());
        new JsonFormat()->write($stream, ['Name', 'Count'], (static fn (): iterable => yield from $rows)());
        $stream->close();
        $writes = CountingStream::$writes;

        // The same bytes as one write per row would give.
        self::assertSame("[\n".implode(",\n", $expected)."\n]\n", implode('', $writes));

        // Every write but the last holds at least 8 KiB and at most 8 KiB and one row: memory stays bounded.
        self::assertCount(9, $writes);
        self::assertLessThan(8_192, \strlen($writes[8]));

        foreach (\array_slice($writes, 0, -1) as $write) {
            self::assertGreaterThanOrEqual(8_192, \strlen($write));
            self::assertLessThan(8_192 + 32, \strlen($write));
        }
    }

    public function testJsonHandsTheBufferOverAsSoonAsItHoldsEightKibibytes(): void
    {
        // Every row and the bytes before it take 64 bytes: 128 of them fill the buffer exactly.
        $value = str_repeat('x', 54);
        $stream = ReportStream::of(CountingStream::open());
        new JsonFormat()->write($stream, ['a'], (static fn (): iterable => yield from array_fill(0, 256, [$value]))());
        $stream->close();

        self::assertSame([8_192, 8_192, 3], array_map(strlen(...), CountingStream::$writes));
    }

    public function testJsonWritesAShortReportInOneWrite(): void
    {
        $stream = ReportStream::of(CountingStream::open());
        new JsonFormat()->write($stream, ['a'], (static fn (): iterable => yield from [['b'], ['c']])());
        $stream->close();

        self::assertSame(["[\n{\"a\":\"b\"},\n{\"a\":\"c\"}\n]\n"], CountingStream::$writes);
    }

    /**
     * @param list<list<bool|float|int|string|null>> $rows
     * @param list<string>                           $columns
     */
    private function write(ReportFormat $format, array $rows = self::ROWS, array $columns = ['Name', 'Count', 'Ratio', 'Paid', 'Note']): string
    {
        $stream = ReportStream::temporary();
        $format->write($stream, $columns, (static fn (): iterable => yield from $rows)());
        $stream->rewind();

        return $stream->contents();
    }
}
