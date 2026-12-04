<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Application\Pdf;

use Phil\MediaBundle\Application\Pdf\PdfAttachment;
use Phil\MediaBundle\Application\Pdf\PdfAttachments;
use Phil\MediaBundle\Tests\Unit\Fixtures\Pdfs;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PdfAttachments::class)]
#[CoversClass(PdfAttachment::class)]
final class PdfAttachmentsTest extends TestCase
{
    public function testTwoFilesOfTheSameNameAreTwoEntries(): void
    {
        $pdf = Pdfs::document([
            1 => '<< /Type /Catalog /Pages 2 0 R /Names << /EmbeddedFiles << /Names [(a) 3 0 R (b) 5 0 R] >> >> >>',
            2 => '<< /Type /Pages /Kids [] /Count 0 >>',
            3 => "<< /Type /Filespec /F (horaire.csv) /UF (horaire.csv) /Desc (L'horaire du samedi) /EF << /F 4 0 R /UF 4 0 R >> >>",
            4 => Pdfs::embedded("nom,heure\nAnne,9 h", 18),
            5 => '<</Type/Filespec/F(HORAIRE.csv)/EF<</F 6 0 R>>>>',
            6 => Pdfs::embedded('x'),
        ]);

        $attachments = PdfAttachments::of($pdf);

        self::assertTrue($attachments->complete);
        self::assertEquals([
            new PdfAttachment('horaire.csv', "L'horaire du samedi", 18, true),
            new PdfAttachment('HORAIRE.csv', null, null, true),
        ], $attachments->files);
        self::assertSame(['horaire.csv'], $attachments->duplicates());
    }

    public function testAFileSpecificationInACompressedObjectStreamIsRead(): void
    {
        $pdf = Pdfs::document([
            1 => '<< /Type /Catalog /Pages 2 0 R >>',
            2 => '<< /Type /Pages /Kids [] /Count 0 >>',
            3 => Pdfs::objectStream([
                10 => '<< /Type /Annot /Subtype /FileAttachment /FS 11 0 R >>',
                11 => '<< /Type /Filespec /F (ignored.txt) /UF <FEFF00E9007400E9002E007400780074> /EF << /F 4 0 R >> >>',
            ]),
            4 => Pdfs::embedded('summer', 6),
            5 => '<< /Type /Filespec /UF <EFBBBF6E6F74c3a92e6d64> /EF 12 0 R >>',
        ]);

        $attachments = PdfAttachments::of($pdf);

        self::assertTrue($attachments->complete);
        self::assertSame(["not\u{e9}.md", "\u{e9}t\u{e9}.txt"], array_map(static fn (PdfAttachment $file): string => $file->name, $attachments->files));
        self::assertSame([null, 6], array_map(static fn (PdfAttachment $file): ?int => $file->size, $attachments->files));
        self::assertSame([], $attachments->duplicates());
    }

    public function testAnUncompressedObjectStreamIsRead(): void
    {
        $pdf = Pdfs::document([1 => '<< /Type /Catalog >>', 2 => Pdfs::objectStream([3 => '<< /F (plain.txt) /EF << >> >>'], '')]);

        self::assertSame(['plain.txt'], array_map(static fn (PdfAttachment $file): string => $file->name, PdfAttachments::of($pdf)->files));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function undecodable(): iterable
    {
        yield 'another filter' => [Pdfs::document([1 => '<< >>', 2 => Pdfs::objectStream([3 => '<< /F (a) /EF << >> >>'], '/LZWDecode')])];
        yield 'two filters' => [Pdfs::document([1 => '<< >>', 2 => str_replace('/Filter /FlateDecode', '/Filter [/FlateDecode /ASCIIHexDecode]', Pdfs::objectStream([3 => '<< >>']))])];
        yield 'data that does not inflate' => [Pdfs::document([1 => '<< >>', 2 => "<< /Type /ObjStm /Filter /FlateDecode /Length 5 >>\nstream\nhello\nendstream"])];
        yield 'a length by reference, data that does not inflate' => [Pdfs::document([1 => '<< >>', 2 => "<< /Type /ObjStm /Filter [/FlateDecode] /Length 9 0 R >>\nstream\nhello\nendstream"])];
    }

    #[DataProvider('undecodable')]
    public function testAnObjectStreamThatCannotBeDecodedMakesTheListIncomplete(string $pdf): void
    {
        self::assertFalse(PdfAttachments::of($pdf)->complete);
    }

    public function testAnObjectStreamWithoutTheEndOfItsDataIsReadToTheEnd(): void
    {
        $pdf = "%PDF-1.7\n1 0 obj << /Type /ObjStm /Length 9 0 R >>\nstream\n3 0 << /F (late.txt) /EF << >> >>";

        self::assertSame(['late.txt'], array_map(static fn (PdfAttachment $file): string => $file->name, PdfAttachments::of($pdf)->files));
        self::assertTrue(PdfAttachments::of($pdf)->complete);
        self::assertFalse(PdfAttachments::of(str_replace('/Length 9 0 R', '/Filter /FlateDecode /Length 9 0 R', $pdf))->complete);
    }

    public function testAStreamThatIsNotAnObjectStreamIsNotRead(): void
    {
        $pdf = Pdfs::document([1 => '<< >>', 2 => "<< /Type /ObjStmX /Filter /FlateDecode /Length 5 >>\nstream\nhello\nendstream", 3 => "<< /Type /XObject /Length 5 >>\nstream\nhello\nendstream"]);

        self::assertEquals(new PdfAttachments([], true), PdfAttachments::of($pdf));
    }

    public function testTheDecodedBytesAreBounded(): void
    {
        $big = (string) gzcompress(str_repeat(' ', PdfAttachments::MAX_DECODED + 1));
        $pdf = Pdfs::document([1 => '<< >>', 2 => '<< /Type /ObjStm /Filter /FlateDecode /Length '.\strlen($big)." >>\nstream\n".$big."\nendstream"]);

        self::assertFalse(PdfAttachments::of($pdf)->complete);
    }

    public function testTheLastBytesAllowedAreDecoded(): void
    {
        $exact = (string) gzcompress(str_repeat(' ', PdfAttachments::MAX_DECODED));
        $pdf = Pdfs::document([1 => '<< >>', 2 => '<< /Type /ObjStm /Filter /FlateDecode /Length '.\strlen($exact)." >>\nstream\n".$exact."\nendstream", 3 => Pdfs::objectStream([4 => '<< >>'])]);

        self::assertFalse(PdfAttachments::of($pdf)->complete);
        self::assertTrue(PdfAttachments::of(Pdfs::document([1 => '<< >>', 2 => '<< /Type /ObjStm /Filter /FlateDecode /Length '.\strlen($exact)." >>\nstream\n".$exact."\nendstream"]))->complete);
    }

    public function testAnEncryptedDocumentCannotBeSaidToCarryNothing(): void
    {
        $pdf = Pdfs::document([
            1 => '<< /Type /Catalog >>',
            2 => '<< /Type /Filespec /F (\223\001) /Desc (secret) /EF << /F 3 0 R >> >>',
            3 => Pdfs::embedded('x', 1),
        ], '/Encrypt 9 0 R');

        $attachments = PdfAttachments::of($pdf);

        self::assertFalse($attachments->complete);
        self::assertEquals([new PdfAttachment('', null, 1, false)], $attachments->files);
        self::assertSame([], $attachments->duplicates());
        self::assertFalse(PdfAttachments::of(str_replace('/Encrypt 9 0 R', '/Encrypt << /Filter /Standard >>', $pdf))->complete);
    }

    public function testTwoNamesThatDifferByTheCaseOfAnAccentedLetterAreDuplicates(): void
    {
        $pdf = Pdfs::document([1 => '<< /UF <FEFF00C9002E006300730076> /EF << >> >>', 2 => '<< /UF <FEFF00E9002E006300730076> /EF << >> >>']);
        $attachments = PdfAttachments::of($pdf);

        self::assertEquals([new PdfAttachment("\u{c9}.csv", null, null, true), new PdfAttachment("\u{e9}.csv", null, null, true)], $attachments->files);
        self::assertSame(["\u{c9}.csv"], $attachments->duplicates());
    }

    public function testTheDictionaryOfAnObjectStreamIsFoundWhateverEndsIt(): void
    {
        $stream = Pdfs::objectStream([3 => '<< /F (inside.txt) /EF << >> >>']);

        foreach ([' /X (a<<)>>', ' /DecodeParms << /Columns 1 >>>>'] as $ending) {
            $attachments = PdfAttachments::of(Pdfs::document([1 => '<< >>', 2 => str_replace(" >>\nstream", $ending."\nstream", $stream)]));

            self::assertTrue($attachments->complete);
            self::assertSame(['inside.txt'], array_map(static fn (PdfAttachment $file): string => $file->name, $attachments->files));
        }
    }

    public function testEveryObjectStreamIsReadWhateverComesBeforeIt(): void
    {
        $stream = Pdfs::objectStream([3 => '<< /F (inside.txt) /EF << >> >>']);
        $read = PdfAttachments::of(Pdfs::document([1 => Pdfs::embedded('x', 1), 2 => $stream]));
        $after = PdfAttachments::of(Pdfs::document([1 => Pdfs::objectStream([4 => '<< >>'], '/LZWDecode'), 2 => $stream]));

        self::assertTrue($read->complete);
        self::assertSame(['inside.txt'], array_map(static fn (PdfAttachment $file): string => $file->name, $read->files));
        self::assertFalse($after->complete);
        self::assertSame(['inside.txt'], array_map(static fn (PdfAttachment $file): string => $file->name, $after->files));
    }

    public function testTheLengthOfAnObjectStreamIsItsDirectLengthOrTheBytesBeforeEndstream(): void
    {
        $data = (string) gzcompress("3 0 << /F (inside.txt) /EF << >> >>\n");
        $direct = "%PDF-1.7\n2 0 obj << /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length ".\strlen($data)." >>\nstream\n".$data;
        $reference = "%PDF-1.7\n2 0 obj << /Type /ObjStm /N 1 /First 4 /Filter /FlateDecode /Length 9 0 R >>\nstream\n".$data;

        self::assertTrue(PdfAttachments::of($direct)->complete);
        self::assertCount(1, PdfAttachments::of($direct)->files);
        self::assertTrue(PdfAttachments::of($reference."\nendstream")->complete);
        self::assertCount(1, PdfAttachments::of($reference."\nendstream")->files);
        self::assertFalse(PdfAttachments::of($reference."\n")->complete);
    }

    public function testTheDecodedBytesOfEveryObjectStreamAreCountedTogether(): void
    {
        $third = (string) gzcompress(str_repeat(' ', intdiv(PdfAttachments::MAX_DECODED, 3) + 1));
        $stream = '<< /Type /ObjStm /Filter /FlateDecode /Length '.\strlen($third)." >>\nstream\n".$third."\nendstream";

        self::assertTrue(PdfAttachments::of(Pdfs::document([1 => $stream, 2 => $stream]))->complete);
        self::assertFalse(PdfAttachments::of(Pdfs::document([1 => $stream, 2 => $stream, 3 => $stream]))->complete);
    }

    public function testASpecificationIsListedOnceAndTheOnesAfterItAreRead(): void
    {
        $names = static fn (string $pdf): array => array_map(static fn (PdfAttachment $file): string => $file->name, PdfAttachments::of($pdf)->files);

        self::assertSame(['a', 'b'], $names('%PDF-1.7 << /F (a) /EF << >> /EF << >> >> << /F (b) /EF << >> >>'));
        self::assertSame(['b'], $names('%PDF-1.7 /EF << >> << /F (b) /EF << >> >>'));
    }

    public function testAFileThatIsNotAPdfCarriesNothing(): void
    {
        self::assertEquals(new PdfAttachments([], true), PdfAttachments::of('GIF89a << /F (a) /EF << >> >>'));
        self::assertEquals(new PdfAttachments([], true), PdfAttachments::of(str_repeat(' ', 1020).'%PDF-1.7 << /F (a) /EF << >> >>'));
        self::assertCount(1, PdfAttachments::of(str_repeat(' ', 1019).'%PDF-1.7 << /F (a) /EF << >> >>')->files);
    }

    public function testTheEscapesOfALiteralStringAreRead(): void
    {
        $pdf = Pdfs::document([1 => '<< /F (a\(b\)\\\\c\101\n\r\t\b\fd\q (nested) e\
f) /EF << >> >>']);

        self::assertSame('a(b)\cA dq (nested) ef', PdfAttachments::of($pdf)->files[0]->name);
    }

    public function testAHexadecimalStringWithAnOddDigitAndSpacesIsRead(): void
    {
        $pdf = Pdfs::document([1 => '<< /F <61 62 6> /EF << >> >>', 2 => '<< /F <> /UF <6> /EF << >> >>']);

        self::assertSame(['ab`', '`'], array_map(static fn (PdfAttachment $file): string => $file->name, PdfAttachments::of($pdf)->files));
    }

    public function testANameIsCutAndCleaned(): void
    {
        $pdf = Pdfs::document([1 => '<< /F ('.str_repeat('é', 300).') /EF << >> >>', 2 => "<< /UF <FFFE6100> /F (\001\002 x\037y ) /EF << >> >>"]);
        $files = PdfAttachments::of(mb_convert_encoding($pdf, 'ISO-8859-1', 'UTF-8'))->files;

        self::assertSame(str_repeat('é', PdfAttachments::MAX_TEXT), $files[0]->name);
        self::assertSame('a', $files[1]->name);
        self::assertSame('x y', PdfAttachments::of(Pdfs::document([1 => "<< /F (\001\002 x\037y ) /EF << >> >>"]))->files[0]->name);
    }

    public function testAMissingNameIsEmptyAndNeverADuplicate(): void
    {
        $pdf = Pdfs::document([1 => '<< /EF << >> >>', 2 => '<< /F 7 0 R /EF << >> >>']);

        self::assertEquals([new PdfAttachment('', null, null, false), new PdfAttachment('', null, null, false)], PdfAttachments::of($pdf)->files);
    }

    public function testOnlyTheKeysOfTheSpecificationItselfAreRead(): void
    {
        $pdf = Pdfs::document([1 => '<< /Type /Filespec /RF << /F (inner.txt) >> /F [(array)] /UF 3 /Desc /Name /EF << /F (stream.txt) >> /F (outer.txt) >>']);

        self::assertEquals([new PdfAttachment('outer.txt', null, null, false)], PdfAttachments::of($pdf)->files);
    }

    public function testABracketInsideANameDoesNotEndTheSpecification(): void
    {
        $pdf = Pdfs::document([1 => '<< /Type /Filespec /Desc (a >> \\) b\\\\) /EF << /F 2 0 R >> /F (after.txt) >>', 2 => Pdfs::embedded('x', 3)]);

        self::assertEquals([new PdfAttachment('after.txt', 'a >> ) b\\', 3, false)], PdfAttachments::of($pdf)->files);
    }

    public function testASpecificationThatNeverClosesIsSkipped(): void
    {
        self::assertSame([], PdfAttachments::of('%PDF-1.7 << /F (a) /EF << /F 2 0 R ')->files);
        self::assertSame([], PdfAttachments::of('%PDF-1.7 /EF << >> (a')->files);
        self::assertSame([], PdfAttachments::of('%PDF-1.7 << /EF << >> (a')->files);
    }

    public function testTheLastDefinitionOfTheStreamGivesTheSize(): void
    {
        $pdf = Pdfs::document([1 => '<< /F (a) /EF << /F 2 0 R >> >>', 2 => Pdfs::embedded('x', 3)])
            ."2 0 obj\n".Pdfs::embedded('xy', 4)."\nendobj\n12 0 obj << /Params << /Size 99 >> >> endobj\n";

        self::assertSame(4, PdfAttachments::of($pdf)->files[0]->size);
        self::assertNull(PdfAttachments::of(Pdfs::document([1 => '<< /F (a) /EF << /F 2 0 R >> >>', 2 => '<< /Length 0 >>']))->files[0]->size);
        self::assertNull(PdfAttachments::of(Pdfs::document([1 => '<< /F (a) /EF << /F 5 0 R >> >>']))->files[0]->size);
        self::assertNull(PdfAttachments::of(Pdfs::document([1 => '<< /F (a) /EF << /F 2 0 R >> >>', 2 => '<< /Params << /Size 1234567890123456789 >> >>']))->files[0]->size);
    }

    public function testTheNumberOfFilesIsBounded(): void
    {
        $objects = [];

        for ($number = 1; $number <= PdfAttachments::MAX_FILES + 1; ++$number) {
            $objects[$number] = '<< /F (f'.$number.') /EF << >> >>';
        }

        $over = PdfAttachments::of(Pdfs::document($objects));
        unset($objects[PdfAttachments::MAX_FILES + 1]);
        $limit = PdfAttachments::of(Pdfs::document($objects));

        self::assertFalse($over->complete);
        self::assertCount(PdfAttachments::MAX_FILES, $over->files);
        self::assertTrue($limit->complete);
        self::assertCount(PdfAttachments::MAX_FILES, $limit->files);
    }
}
