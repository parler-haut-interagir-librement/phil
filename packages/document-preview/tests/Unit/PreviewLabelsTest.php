<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit;

use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\PreviewLabels;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PreviewLabels::class)]
#[CoversClass(InvalidDocument::class)]
final class PreviewLabelsTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string, string}>
     */
    public static function sizes(): iterable
    {
        yield 'nothing' => [0, "0\u{00A0}B", "0\u{00A0}o"];
        yield 'the last whole bytes' => [999, "999\u{00A0}B", "999\u{00A0}o"];
        yield 'a kilobyte' => [1000, "1.0\u{00A0}kB", "1,0\u{00A0}ko"];
        yield 'kilobytes rounded to one decimal' => [2_450_001, "2.5\u{00A0}MB", "2,5\u{00A0}Mo"];
        yield 'kilobytes that round to a megabyte' => [999_950, "1.0\u{00A0}MB", "1,0\u{00A0}Mo"];
        yield 'kilobytes that stay below' => [999_949, "999.9\u{00A0}kB", "999,9\u{00A0}ko"];
        yield 'gigabytes' => [3_200_000_000, "3.2\u{00A0}GB", "3,2\u{00A0}Go"];
        yield 'thousands of gigabytes, in gigabytes' => [4_000_000_000_000, "4000.0\u{00A0}GB", "4000,0\u{00A0}Go"];
    }

    #[DataProvider('sizes')]
    public function testASizeIsWrittenInSiUnitsWithOneDecimalPastTheBytes(int $bytes, string $english, string $french): void
    {
        self::assertSame($english, PreviewLabels::english()->size($bytes));
        self::assertSame($french, PreviewLabels::french()->size($bytes));
    }

    public function testTheLinkNamesTheDocumentItsFormatAndItsSizeWhenKnown(): void
    {
        self::assertSame("Download “Slides” (PDF, 2.4\u{00A0}MB)", PreviewLabels::english()->link(DocumentFormat::Pdf, 'Slides', 2_400_000));
        self::assertSame('Download “Notes” (ODT)', PreviewLabels::english()->link(DocumentFormat::Odt, 'Notes', null));
        self::assertSame("Télécharger «\u{00A0}Lettre\u{00A0}» (DOCX, 12,0\u{00A0}ko)", PreviewLabels::french()->link(DocumentFormat::Docx, 'Lettre', 12_000));
    }

    public function testATitleThatNamesAPlaceholderIsWrittenAsItIs(): void
    {
        self::assertSame('Download “{details}” (PDF)', PreviewLabels::english()->link(DocumentFormat::Pdf, '{details}', null));
    }

    public function testTheMessagesAreInTheLanguageOfThePage(): void
    {
        self::assertSame('This browser does not show PDF documents in the page: the link below opens this one.', PreviewLabels::english()->unavailable);
        self::assertSame("Ce navigateur n’affiche pas les documents PDF dans la page\u{00A0}: le lien ci-dessous ouvre celui-ci.", PreviewLabels::french()->unavailable);
    }

    public function testAPageImageIsNamedByItsPageAndTheDocument(): void
    {
        self::assertSame('Page 2 of “Slides”', PreviewLabels::english()->pageImage('Slides', 2));
        self::assertSame("Page 1 de «\u{00A0}Lettre\u{00A0}»", PreviewLabels::french()->pageImage('Lettre', 1));
        self::assertSame('Page {page} of “Slides”', PreviewLabels::english()->pageTemplate('Slides'));
        self::assertSame('Page 3 of “{title}”', PreviewLabels::english()->pageImage('{title}', 3));
    }

    public function testTheButtonOfTheScriptedViewerIsInTheLanguageOfThePage(): void
    {
        self::assertSame('Show the document in the page', PreviewLabels::english()->openViewer);
        self::assertSame('Afficher le document dans la page', PreviewLabels::french()->openViewer);
    }

    /**
     * @return iterable<string, array{string, list<string>, string, string}>
     */
    public static function invalidLabels(): iterable
    {
        $units = ['B', 'kB', 'MB', 'GB'];
        yield 'a link without the title' => ['Download ({details})', $units, 'Page {page} of {title}', 'The text of the link names the document and its details with {title} and {details}; got "Download ({details})".'];
        yield 'a link without the details' => ['Download {title}', $units, 'Page {page} of {title}', 'The text of the link names the document and its details with {title} and {details}; got "Download {title}".'];
        yield 'three units' => ['{title} ({details})', ['B', 'kB', 'MB'], 'Page {page} of {title}', 'A size is written in bytes, kilo, mega or giga: four units; got 3.'];
        yield 'a page image without its page' => ['{title} ({details})', $units, 'A page of {title}', 'The text of a page image names its page and the document with {page} and {title}; got "A page of {title}".'];
        yield 'a page image without the document' => ['{title} ({details})', $units, 'Page {page}', 'The text of a page image names its page and the document with {page} and {title}; got "Page {page}".'];
    }

    /**
     * @param list<string> $units
     */
    #[DataProvider('invalidLabels')]
    public function testLabelsThatCannotWriteAPreviewAreRefused(string $link, array $units, string $pageImage, string $reason): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs($reason);

        new PreviewLabels($link, 'Unavailable.', $units, '.', $pageImage, 'Open');
    }
}
