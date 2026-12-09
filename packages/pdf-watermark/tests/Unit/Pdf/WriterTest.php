<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Tests\Unit\Pdf;

use Phil\PdfWatermark\Pdf\Dictionary;
use Phil\PdfWatermark\Pdf\Document;
use Phil\PdfWatermark\Pdf\Name;
use Phil\PdfWatermark\Pdf\Parser;
use Phil\PdfWatermark\Pdf\Reference;
use Phil\PdfWatermark\Pdf\Stream;
use Phil\PdfWatermark\Pdf\Writer;
use Phil\PdfWatermark\Tests\Fixtures\PdfBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use stdClass;

#[CoversClass(Writer::class)]
#[CoversClass(Dictionary::class)]
final class WriterTest extends TestCase
{
    public function testValuesAreWritten(): void
    {
        self::assertSame('null', Writer::value(null));
        self::assertSame('true', Writer::value(true));
        self::assertSame('false', Writer::value(false));
        self::assertSame('-12', Writer::value(-12));
        self::assertSame('<28290a>', Writer::value("()\n"));
        self::assertSame('<>', Writer::value(''));
        self::assertSame('/Type', Writer::value(new Name('Type')));
        self::assertSame('12 3 R', Writer::value(new Reference(12, 3)));
        self::assertSame('[1 /A [true]]', Writer::value([1, new Name('A'), [true]]));
        self::assertSame('[]', Writer::value([]));
        self::assertSame('<</A 1 /B <</C null>>>>', Writer::value(new Dictionary(['A' => 1, 'B' => new Dictionary(['C' => null])])));
        self::assertSame('<<>>', Writer::value(new Dictionary()));
        self::assertSame("<</Length 3>>\nstream\nabc\nendstream", Writer::value(new Stream(new Dictionary(['Length' => 99]), 'abc')));
        self::assertSame('null', Writer::value(new stdClass()));
    }

    #[TestWith([0.45, '0.45'])]
    #[TestWith([18.0, '18'])]
    #[TestWith([-0.00001, '0'])]
    #[TestWith([-2.5, '-2.5'])]
    #[TestWith([1.23456, '1.2346'])]
    #[TestWith([100.0, '100'])]
    #[TestWith([\INF, '0'])]
    #[TestWith([\NAN, '0'])]
    public function testRealsAreWrittenWithoutExponent(float $value, string $written): void
    {
        self::assertSame($written, Writer::value($value));
    }

    public function testNamesAreEscaped(): void
    {
        self::assertSame('/A#20B#23#2F#28#29#3C#3E#5B#5D#7B#7D#25#C3#A9#7F', Writer::value(new Name('A B#/()<>[]{}%é'."\x7F")));
        self::assertSame('/', Writer::value(new Name('')));
        self::assertSame('<</1 /2>>', Writer::value(new Dictionary(['1' => new Name('2')])));
    }

    public function testWrittenValuesAreReadBack(): void
    {
        $value = new Dictionary(['Odd Key' => [1, 2.5, 'bytes ()', new Name('A/B'), new Reference(3, 0), null, true], 'Nested' => new Dictionary(['X' => -1])]);

        self::assertEquals($value, new Parser(Writer::value($value))->value());
    }

    public function testAnUpdateWithATableFollowsTheOriginal(): void
    {
        $original = PdfBuilder::pages(['A'])->table();
        $document = Document::read($original);
        $update = Writer::update($original, $document, [11 => [0, new Stream(new Dictionary(), 'new')], 13 => [0, 'x'], 12 => [0, 'y'], 20 => [2, 'z']], new Dictionary(['Root' => new Reference(1, 0)]));

        self::assertSame($original, substr($update, 0, \strlen($original)));
        $tail = substr($update, \strlen($original));
        self::assertMatchesRegularExpression("/^11 0 obj\n<<\\/Length 3>>\nstream\nnew\nendstream\nendobj\n12 0 obj\n<79>\nendobj\n13 0 obj\n<78>\nendobj\n20 2 obj\n<7a>\nendobj\nxref\n11 3\n(\\d{10}) 00000 n\r\n\\d{10} 00000 n\r\n\\d{10} 00000 n\r\n20 1\n\\d{10} 00002 n\r\ntrailer\n<<\\/Root 1 0 R \\/Prev \\d+ \\/Size 21>>\nstartxref\n(\\d+)\n%%EOF\n$/", $tail);

        $updated = Document::read($update);

        self::assertFalse($updated->usesXrefStream());
        self::assertSame(\strlen($original) + $this->offset($tail, "\nxref\n") + 1, $updated->startxref());
        self::assertSame($document->startxref(), $updated->trailer()->get('Prev'));
        self::assertEquals(new Stream(new Dictionary(['Length' => 3]), 'new'), $updated->object(11));
        self::assertSame('z', $updated->object(20));
        self::assertInstanceOf(Dictionary::class, $updated->object(2));
    }

    public function testAnUpdateOfAFileWithoutAFinalLineBreakStartsOnANewLine(): void
    {
        $original = rtrim(PdfBuilder::pages(['A'])->table());
        $update = Writer::update($original, Document::read($original), [11 => [0, 'x']], new Dictionary(['Root' => new Reference(1, 0)]));

        self::assertStringStartsWith($original."\n11 0 obj", $update);
        self::assertSame('x', Document::read($update)->object(11));

        $original = rtrim(PdfBuilder::pages(['A'])->table())."\r";
        $update = Writer::update($original, Document::read($original), [11 => [0, 'x']], new Dictionary(['Root' => new Reference(1, 0)]));

        self::assertStringStartsWith($original.'11 0 obj', $update);
    }

    public function testTheSizeOfAnUpdateIsTheLargestOfTheFileAndItsObjects(): void
    {
        $original = PdfBuilder::pages(['A'])->table();
        $update = Writer::update($original, Document::read($original), [11 => [0, 'x']], new Dictionary());

        self::assertSame(12, Document::read($update)->trailer()->get('Size'));
    }

    public function testAnUpdateOfACompressedFileEndsWithACrossReferenceStream(): void
    {
        $original = PdfBuilder::pages(['A'])->pack(1, 2, 3)->compressed();
        $document = Document::read($original);
        $update = Writer::update($original, $document, [10 => [0, 'p'], 3 => [0, 'f'], 4 => [1, 'g']], new Dictionary(['Root' => new Reference(1, 0)]));
        $tail = substr($update, \strlen($original));

        self::assertMatchesRegularExpression("/^3 0 obj\n<66>\nendobj\n4 1 obj\n<67>\nendobj\n10 0 obj\n<70>\nendobj\n14 0 obj\n<<\\/Root 1 0 R \\/Prev \\d+ \\/Type \\/XRef \\/Size 15 \\/W \\[1 8 2\\] \\/Index \\[3 2 10 1 14 1\\] \\/Length 44>>\nstream\n/", $tail);

        $updated = Document::read($update);

        self::assertTrue($updated->usesXrefStream());
        self::assertSame(\strlen($original) + $this->offset($tail, "\n14 0 obj") + 1, $updated->startxref());
        self::assertSame('f', $updated->object(3));
        self::assertSame('g', $updated->object(4));
        self::assertSame('p', $updated->object(10));
        self::assertInstanceOf(Dictionary::class, $updated->object(2), 'still in its object stream');
        self::assertSame(15, $updated->size());
        $xref = $updated->object(14);
        self::assertInstanceOf(Stream::class, $xref);
        self::assertSame(
            "\x01".pack('J', \strlen($original))."\x00\x00"
            ."\x01".pack('J', \strlen($original) + 20)."\x00\x01"
            ."\x01".pack('J', \strlen($original) + 40)."\x00\x00"
            ."\x01".pack('J', $updated->startxref())."\x00\x00",
            $xref->data,
        );
        self::assertStringEndsWith("\nendstream\nendobj\nstartxref\n".$updated->startxref()."\n%%EOF\n", $update);
    }

    public function testTheCrossReferenceStreamOfAnUpdateTakesTheNumberPastItsObjects(): void
    {
        $original = PdfBuilder::pages(['A'])->pack(1)->compressed();
        $update = Writer::update($original, Document::read($original), [30 => [0, 'p']], new Dictionary(['Root' => new Reference(1, 0)]));

        self::assertStringContainsString("\n31 0 obj\n<</Root 1 0 R", $update);
        self::assertSame(32, Document::read($update)->size());
    }

    private function offset(string $haystack, string $needle): int
    {
        $offset = strpos($haystack, $needle);
        self::assertIsInt($offset);

        return $offset;
    }
}
