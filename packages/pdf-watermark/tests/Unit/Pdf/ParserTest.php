<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Tests\Unit\Pdf;

use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Pdf\Dictionary;
use Phil\PdfWatermark\Pdf\Name;
use Phil\PdfWatermark\Pdf\Parser;
use Phil\PdfWatermark\Pdf\Reference;
use Phil\PdfWatermark\Pdf\Stream;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Parser::class)]
#[CoversClass(UnreadablePdf::class)]
#[CoversClass(Dictionary::class)]
#[CoversClass(Name::class)]
#[CoversClass(Reference::class)]
#[CoversClass(Stream::class)]
final class ParserTest extends TestCase
{
    public function testWhitespaceAndCommentsAreSkipped(): void
    {
        $parser = new Parser(" \t% a comment\r\n%another\n\x00\x0C 42");
        $parser->skipSpace();

        self::assertSame(27, $parser->position());
        self::assertSame(42, $parser->value());
    }

    public function testACommentAtTheEndEndsTheSpace(): void
    {
        $parser = new Parser(' % to the end');
        $parser->skipSpace();

        self::assertSame(13, $parser->position());
    }

    public function testAKeywordIsFollowedByADelimiterOrTheEnd(): void
    {
        self::assertTrue(new Parser(' obj')->keyword('obj'));
        self::assertTrue(new Parser('obj<<')->keyword('obj'));
        self::assertFalse(new Parser('objects')->keyword('obj'));
        self::assertFalse(new Parser('ob')->keyword('obj'));

        $parser = new Parser('  trailer <<');
        self::assertTrue($parser->keyword('trailer'));
        self::assertSame(9, $parser->position());

        $parser = new Parser('  trailers');
        self::assertFalse($parser->keyword('trailer'));
        self::assertSame(2, $parser->position());
    }

    public function testAnIntegerIsReadOrLeft(): void
    {
        $parser = new Parser(' 0012 x');
        self::assertSame(12, $parser->integer());
        self::assertSame(5, $parser->position());
        self::assertNull($parser->integer());
        self::assertSame(6, $parser->position());
    }

    public function testNamesAreDecoded(): void
    {
        $parser = new Parser('/Type/A#20B#2x /');

        self::assertEquals(new Name('Type'), $parser->value());
        self::assertEquals(new Name('A B#2x'), $parser->value());
        self::assertEquals(new Name(''), $parser->value());
        self::assertSame(16, $parser->position());
    }

    #[TestWith(['(plain)', 'plain'])]
    #[TestWith(['(a (nested) one)', 'a (nested) one'])]
    #[TestWith(['(\\n\\r\\t\\b\\f\\(\\)\\\\\\q)', "\n\r\t\x08\x0C()\\q"])]
    #[TestWith(['(\\101\\60\\0063\\777)', "A0\x063\xFF"])]
    #[TestWith(["(one \\\r\ntwo \\\rthree \\\nfour)", 'one two three four'])]
    #[TestWith(['()', ''])]
    public function testLiteralStringsAreUnescaped(string $source, string $value): void
    {
        $parser = new Parser($source.' 1');

        self::assertSame($value, $parser->value());
        self::assertSame(1, $parser->value());
    }

    #[TestWith(["<48 65\n6C6c6F>", 'Hello'])]
    #[TestWith(['<414>', 'A@'])]
    #[TestWith(['<>', ''])]
    public function testHexadecimalStringsAreDecoded(string $source, string $value): void
    {
        $parser = new Parser($source.' 1');

        self::assertSame($value, $parser->value());
        self::assertSame(1, $parser->value());
    }

    public function testDictionariesAndArraysNest(): void
    {
        $value = new Parser('<< /A [1 2.5 (x) [true false null] << /B /C >>] /D 3 0 R /A 7 >>')->value();

        self::assertEquals(new Dictionary(['A' => 7, 'D' => new Reference(3, 0)]), $value);

        $value = new Parser('[1 2 3 0 R 4 /N<<>>]')->value();

        self::assertEquals([1, 2, new Reference(3, 0), 4, new Name('N'), new Dictionary()], $value);
        self::assertEquals([1, 2.5, 'x', [true, false, null], new Dictionary(['B' => new Name('C')])], new Parser('[1 2.5 (x) [true false null] << /B /C >>]')->value());
    }

    #[TestWith(['42', 42])]
    #[TestWith(['-42', -42])]
    #[TestWith(['+42', 42])]
    #[TestWith(['4.', 4.0])]
    #[TestWith(['-.5', -0.5])]
    #[TestWith(['3.25', 3.25])]
    #[TestWith(['.5', 0.5])]
    #[TestWith(['5.0', 5.0])]
    public function testNumbersAreRead(string $source, int|float $value): void
    {
        self::assertSame($value, new Parser($source)->value());
    }

    public function testANumberFollowedByAnotherIsNoReference(): void
    {
        $parser = new Parser('1 2 3');

        self::assertSame(1, $parser->value());
        self::assertSame(1, $parser->position());
        self::assertSame(2, $parser->value());
        self::assertSame(3, $parser->value());
    }

    public function testASignedNumberIsNeverAReference(): void
    {
        $parser = new Parser('+1 0 R');

        self::assertSame(1, $parser->value());
        self::assertSame(0, $parser->value());
    }

    #[TestWith(['', 'it ends where a value was expected.'])]
    #[TestWith(['   ', 'it ends where a value was expected.'])]
    #[TestWith(['(open', 'a string has no end.'])]
    #[TestWith(['<41', 'a hexadecimal string has no end.'])]
    #[TestWith(['<4G>', 'a hexadecimal string holds something else than digits.'])]
    #[TestWith(['<< 1 2 >>', 'a dictionary has a key that is not a name.'])]
    #[TestWith(['<< /A 1', 'a dictionary has a key that is not a name.'])]
    #[TestWith(['<< /A ', 'it ends where a value was expected.'])]
    #[TestWith(['[1 2', 'it ends where a value was expected.'])]
    #[TestWith(['- ', 'a number is expected at offset 0.'])]
    #[TestWith(['  endobj', 'a value is expected at offset 2.'])]
    #[TestWith([')', 'a value is expected at offset 0.'])]
    public function testWhatIsNoValueIsRefused(string $source, string $reason): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: '.$reason);

        new Parser($source)->value();
    }

    public function testDictionariesNestUpTo64Levels(): void
    {
        self::assertInstanceOf(Dictionary::class, new Parser(str_repeat('<</A ', 64).'1'.str_repeat('>>', 64))->value());

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: its objects are nested too deep.');

        new Parser(str_repeat('<</A ', 65).'1'.str_repeat('>>', 65))->value();
    }

    public function testAnArrayMayEndAfterSpace(): void
    {
        self::assertSame([1], new Parser('[ 1 ]')->value());
        self::assertSame([], new Parser('[ ]')->value());
    }

    public function testValuesNestUpTo64Levels(): void
    {
        self::assertIsArray(new Parser(str_repeat('[', 65).str_repeat(']', 65))->value());

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: its objects are nested too deep.');

        new Parser(str_repeat('[', 66).str_repeat(']', 66))->value();
    }

    public function testAnIndirectObjectIsReadAtItsOffset(): void
    {
        $parser = new Parser("junk\n12 3 obj\n<< /A 1 >>\nendobj");

        self::assertEquals([12, 3, new Dictionary(['A' => 1])], $parser->indirect(4));
        self::assertEquals([12, 3, 1], new Parser("junk\x0012 3 obj 1 endobj")->indirect(4));
    }

    #[TestWith([-1])]
    #[TestWith([1])]
    #[TestWith([40])]
    public function testNoObjectAtTheOffsetIsRefused(int $offset): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: '.\sprintf('no object starts at offset %d.', $offset));

        new Parser('1 0 obj 5 endobj')->indirect($offset);
    }

    public function testAStreamIsReadByItsLength(): void
    {
        $parser = new Parser("1 0 obj << /Length 9 >> stream\r\nendstream\r\nendstream(x)");

        self::assertEquals([1, 0, new Stream(new Dictionary(['Length' => 9]), 'endstream')], $parser->indirect(0));
        self::assertSame('x', $parser->value());

        $parser = new Parser("1 0 obj << /Length 2 >> stream\r\rab\nendstream");
        [, , $stream] = $parser->indirect(0);

        self::assertInstanceOf(Stream::class, $stream);
        self::assertSame("\rab", $stream->data, 'one line break, not two, starts the data');
    }

    public function testAStreamWithItsLengthApartIsReadThroughTheResolver(): void
    {
        $parser = new Parser("1 0 obj << /Length 2 0 R >> stream\nabcendstream 7", static fn (Reference $reference): int => 3 + $reference->number - 2);

        self::assertEquals([1, 0, new Stream(new Dictionary(['Length' => new Reference(2, 0)]), 'abc')], $parser->indirect(0));
        self::assertSame(7, $parser->value());
    }

    #[TestWith(["1 0 obj << /Length 99 >> stream\nabc\r\nendstream", 'abc'])]
    #[TestWith(["1 0 obj << /Length 1 >> stream\nabc\nendstream", 'abc'])]
    #[TestWith(["1 0 obj << /Length -1 >> stream\nabc\rendstream", 'abc'])]
    #[TestWith(["1 0 obj << /Length 99999999999999999999 >> stream\nabc\rendstream", 'abc'])]
    #[TestWith(["1 0 obj << /Length 2 0 R >> stream\nab\n\nendstream", 'ab'])]
    #[TestWith(["1 0 obj << >> stream\r\nab\r\n\r\nendstream", "ab\r\n"])]
    public function testAStreamOfAWrongLengthEndsAtItsEndstream(string $source, string $data): void
    {
        $parser = new Parser($source.'(x)');
        [, , $stream] = $parser->indirect(0);

        self::assertInstanceOf(Stream::class, $stream);
        self::assertSame($data, $stream->data);
        self::assertSame('x', $parser->value());
    }

    public function testAStreamWithoutItsEndIsRefused(): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: a stream has no end.');

        new Parser("1 0 obj << /Length 99 >> stream\nabc")->indirect(0);
    }

    public function testOnlyADictionaryCarriesAStream(): void
    {
        $parser = new Parser('1 0 obj [1] stream');

        self::assertSame([1, 0, [1]], $parser->indirect(0));
    }
}
