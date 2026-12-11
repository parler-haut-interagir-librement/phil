<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit;

use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\FormatSniffer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(FormatSniffer::class)]
#[CoversClass(DocumentFormat::class)]
final class FormatSnifferTest extends TestCase
{
    private const string ODT = 'application/vnd.oasis.opendocument.text';

    /**
     * @return iterable<string, array{string, string, ?DocumentFormat}>
     */
    public static function files(): iterable
    {
        yield 'a PDF 1.7' => ['slides.pdf', "%PDF-1.7\n%âãÏÓ\n1 0 obj", DocumentFormat::Pdf];
        yield 'a PDF 2.0, its extension in capitals' => ['SLIDES.PDF', '%PDF-2.0', DocumentFormat::Pdf];
        yield 'a PDF header at the 1024th byte' => ['slides.pdf', str_repeat(' ', 1024).'%PDF-1.4', DocumentFormat::Pdf];
        yield 'a PDF header past the first 1024 bytes' => ['slides.pdf', str_repeat(' ', 1025).'%PDF-1.4', null];
        yield 'a PDF of an unknown version' => ['slides.pdf', '%PDF-3.0', null];
        yield 'HTML named as a PDF' => ['slides.pdf', '<html><script>alert(1)</script>', null];
        yield 'an ODT' => ['notes.odt', self::odfHead(self::ODT), DocumentFormat::Odt];
        yield 'an ODT, its head cut after the media type' => ['notes.odt', substr(self::odfHead(self::ODT), 0, 77), DocumentFormat::Odt];
        yield 'an ODT, its head cut in the media type' => ['notes.odt', substr(self::odfHead(self::ODT), 0, 76), null];
        yield 'an ODT template named as an ODT' => ['notes.odt', self::odfHead(self::ODT.'-template'), null];
        yield 'a spreadsheet named as an ODT' => ['notes.odt', self::odfHead('application/vnd.oasis.opendocument.spreadsheet'), null];
        yield 'a compressed mimetype entry' => ['notes.odt', self::odfHead(self::ODT, method: 8), null];
        yield 'a mimetype entry of the wrong size' => ['notes.odt', self::odfHead(self::ODT, size: 40), null];
        yield 'a mimetype entry with an extra field' => ['notes.odt', self::odfHead(self::ODT, extraLength: 4), null];
        yield 'a mimetype entry whose name runs on' => ['notes.odt', self::odfHead(self::ODT, nameLength: 9), null];
        yield 'an ODF head outside a ZIP archive' => ['notes.odt', 'XX'.substr(self::odfHead(self::ODT), 2), null];
        yield 'a PDF named as an ODT' => ['notes.odt', '%PDF-1.7', null];
        yield 'a ZIP archive named as a DOCX' => ['letter.docx', "PK\x03\x04\x14\x00\x06\x00", DocumentFormat::Docx];
        yield 'a PDF named as a DOCX' => ['letter.docx', '%PDF-1.7', null];
        yield 'a name with no extension' => ['slides', '%PDF-1.7', null];
        yield 'an extension we do not preview' => ['slides.html', '%PDF-1.7', null];
        yield 'an empty file' => ['slides.pdf', '', null];
    }

    #[DataProvider('files')]
    public function testTheFormatIsTheOneTheNameNamesWhenTheBytesConfirmIt(string $fileName, string $head, ?DocumentFormat $expected): void
    {
        self::assertSame($expected, FormatSniffer::sniff($fileName, $head));
    }

    public function testAShortZipHeadIsRefusedWithoutAnError(): void
    {
        self::assertNull(FormatSniffer::sniff('notes.odt', "PK\x03\x04\x14\x00"));
    }

    private static function odfHead(string $mediaType, int $method = 0, ?int $size = null, int $nameLength = 8, int $extraLength = 0): string
    {
        $size ??= \strlen($mediaType);

        return "PK\x03\x04".pack('vvvvvVVVvv', 20, 0, $method, 0, 0, 0, $size, $size, $nameLength, $extraLength)
            .'mimetype'.$mediaType.'PK';
    }
}
