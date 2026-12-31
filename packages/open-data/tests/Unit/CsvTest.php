<?php

declare(strict_types=1);

namespace Phil\OpenData\Tests\Unit;

use Phil\OpenData\Csv;
use Phil\OpenData\Field;
use Phil\OpenData\FieldType;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Csv::class)]
final class CsvTest extends TestCase
{
    public function testItWritesAHeaderAndRowsWithCrlf(): void
    {
        $fields = [new Field('name', FieldType::String, 'Name'), new Field('total', FieldType::Integer, 'Total')];

        self::assertSame("name,total\r\nEast,12\r\nWest,\r\n", Csv::write($fields, [['East', '12'], ['West', '']]));
        self::assertSame("name,total\r\n", Csv::write($fields, []));
    }

    public function testItQuotesWhatWouldSplitACell(): void
    {
        $fields = [new Field('a', FieldType::String, 'A'), new Field('b', FieldType::String, 'B'), new Field('c', FieldType::String, 'C'), new Field('d', FieldType::String, 'D')];

        self::assertSame("a,b,c,d\r\n\"x,y\",\"say \"\"hi\"\"\",\"one\ntwo\",\"cr\rhere\"\r\n", Csv::write($fields, [['x,y', 'say "hi"', "one\ntwo", "cr\rhere"]]));
    }

    public function testItReadsBackWhatItWrote(): void
    {
        $fields = [new Field('a', FieldType::String, 'A'), new Field('b', FieldType::Integer, 'B')];

        self::assertSame([['a', 'b'], ['x, "y"', '-1'], ["one\r\ntwo\\", ''], ["'=cmd", '3']], Csv::read(Csv::write($fields, [['x, "y"', '-1'], ["one\r\ntwo\\", ''], ['=cmd', '3']])));
        self::assertSame(["'=cmd", '-1'], [Csv::written($fields[0], '=cmd'), Csv::written($fields[1], '-1')]);
        self::assertSame([['b'], [''], ['4']], Csv::read(Csv::write([$fields[1]], [[''], ['4']])));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function cells(): iterable
    {
        yield 'equals' => ['=SUM(A1)', "'=SUM(A1)"];
        yield 'plus' => ['+1', "'+1"];
        yield 'minus' => ['-1', "'-1"];
        yield 'at' => ['@cmd', "'@cmd"];
        yield 'tab' => ["\tx", "'\tx"];
        yield 'carriage return' => ["\rx", "'\rx"];
        yield 'line feed' => ["\nx", "'\nx"];
        yield 'full-width equals' => ["\u{FF1D}1", "'\u{FF1D}1"];
        yield 'full-width plus' => ["\u{FF0B}1", "'\u{FF0B}1"];
        yield 'full-width minus' => ["\u{FF0D}1", "'\u{FF0D}1"];
        yield 'full-width at' => ["\u{FF20}A1", "'\u{FF20}A1"];
        yield 'another full-width sign' => ["\u{FF1C}1", "\u{FF1C}1"];
        yield 'inside' => ['a=b', 'a=b'];
        yield 'plain' => ['Rimouski', 'Rimouski'];
        yield 'empty' => ['', ''];
    }

    #[DataProvider('cells')]
    public function testItNeutralisesAFormula(string $cell, string $expected): void
    {
        self::assertSame($expected, Csv::neutralised($cell));
    }

    public function testItNeutralisesTextOnly(): void
    {
        $fields = [new Field('label', FieldType::String, 'Label'), new Field('change', FieldType::Number, 'Change')];

        self::assertSame("label,change\r\n'-loss,-2.5\r\n", Csv::write($fields, [['-loss', '-2.5']]));
    }
}
