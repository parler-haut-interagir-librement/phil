<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit;

use Phil\DocumentPreview\DocumentFormat;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DocumentFormat::class)]
final class DocumentFormatTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?DocumentFormat}>
     */
    public static function fileNames(): iterable
    {
        yield 'a PDF' => ['slides.pdf', DocumentFormat::Pdf];
        yield 'an extension in capitals' => ['Letter.DOCX', DocumentFormat::Docx];
        yield 'the last extension' => ['notes.pdf.odt', DocumentFormat::Odt];
        yield 'a name that ends in a format without a dot' => ['mypdf', null];
        yield 'a name that ends in a dot' => ['slides.', null];
        yield 'an extension we do not preview' => ['slides.pptx', null];
    }

    #[DataProvider('fileNames')]
    public function testTheFormatIsNamedByTheLastExtension(string $fileName, ?DocumentFormat $expected): void
    {
        self::assertSame($expected, DocumentFormat::fromFileName($fileName));
    }

    public function testEachFormatHasItsRegisteredMediaTypeAndOnlyAPdfOpensInThePage(): void
    {
        self::assertSame(['application/pdf', 'PDF', true], [DocumentFormat::Pdf->mediaType(), DocumentFormat::Pdf->label(), DocumentFormat::Pdf->opensInPage()]);
        self::assertSame(
            ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'DOCX', false],
            [DocumentFormat::Docx->mediaType(), DocumentFormat::Docx->label(), DocumentFormat::Docx->opensInPage()],
        );
        self::assertSame(
            ['application/vnd.oasis.opendocument.text', 'ODT', false],
            [DocumentFormat::Odt->mediaType(), DocumentFormat::Odt->label(), DocumentFormat::Odt->opensInPage()],
        );
    }
}
