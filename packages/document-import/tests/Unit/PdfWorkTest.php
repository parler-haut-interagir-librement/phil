<?php

declare(strict_types=1);

namespace Phil\DocumentImport\Tests\Unit;

use Phil\DocumentImport\DocumentImporter;
use Phil\DocumentImport\Exception\LimitExceeded;
use Phil\DocumentImport\Format;
use Phil\DocumentImport\Internal\Builder;
use Phil\DocumentImport\Internal\Pdf\PdfBudget;
use Phil\DocumentImport\Internal\Pdf\PdfContent;
use Phil\DocumentImport\Internal\Pdf\PdfDictionary;
use Phil\DocumentImport\Internal\Pdf\PdfDocument;
use Phil\DocumentImport\Internal\Pdf\PdfImages;
use Phil\DocumentImport\Internal\Pdf\PdfLine;
use Phil\DocumentImport\Internal\Pdf\PdfName;
use Phil\DocumentImport\Internal\Pdf\PdfReader;
use Phil\DocumentImport\Internal\Pdf\PdfRun;
use Phil\DocumentImport\Limits;
use Phil\DocumentImport\MediaFolder;
use Phil\DocumentImport\Tests\Unit\Fixture\Pdf;
use Phil\SvgSanitizer\SvgSanitizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The work a PDF may ask for: content operators counted each time a form is drawn, links checked against the runs
 * of their page, long lines read once.
 */
#[CoversClass(PdfBudget::class)]
#[CoversClass(PdfContent::class)]
#[CoversClass(PdfReader::class)]
#[CoversClass(PdfLine::class)]
#[CoversClass(Limits::class)]
final class PdfWorkTest extends TestCase
{
    public function testTheBudgetCountsUpToItsLimit(): void
    {
        $budget = new PdfBudget(3, 100);
        $budget->spend(2);
        $budget->spend(1);

        $this->expectExceptionObject(LimitExceeded::because('The PDF asks for more than 3 operations to read its pages.'));
        $budget->spend(1);
    }

    public function testTheDefaultLimitIsAMillionOperations(): void
    {
        self::assertSame(1_000_000, new Limits()->operations);
        self::assertSame(7, new Limits(operations: 7)->operations);
    }

    public function testTheBudgetCountsTheTextShownUpToItsLimit(): void
    {
        $budget = new PdfBudget(1, 5);
        $budget->show(3);
        $budget->show(2);

        $this->expectExceptionObject(LimitExceeded::because('The pages of the PDF show more than 5 bytes of text.'));
        $budget->show(1);
    }

    public function testTheDefaultLimitOfTextIsSixtyFourMebibytes(): void
    {
        self::assertSame(64 * 1024 * 1024, new Limits()->textBytes);
        self::assertSame(7, new Limits(textBytes: 7)->textBytes);
    }

    public function testEachStringShownCountsItsCodesAndItsText(): void
    {
        // "One": 3 codes and 3 bytes; "Two" as much; the space of the gap 1; "Three" 5 and 5.
        $pdf = new Pdf()->page('BT /F1 12 Tf 72 700 Td (One) Tj [(Two) -300 (Three)] TJ ET')->bytes();

        self::assertSame(['text' => 'OneTwo Three'], new DocumentImporter(limits: new Limits(textBytes: 23))->import($pdf, Format::Pdf)->document->blocks[0]->data);

        $this->expectExceptionObject(LimitExceeded::because('The pages of the PDF show more than 22 bytes of text.'));
        new DocumentImporter(limits: new Limits(textBytes: 22))->import($pdf, Format::Pdf);
    }

    public function testTheTextACMapGivesIsCountedBeforeItIsKept(): void
    {
        $pdf = new Pdf();
        $cmap = "begincodespacerange <00> <FF> endcodespacerange\n1 beginbfchar <41> <".str_repeat('0058', 100).'> endbfchar';
        $map = $pdf->add('<< /Length '.\strlen($cmap)." >>\nstream\n".$cmap."\nendstream");
        $font = $pdf->add('<< /Type /Font /Subtype /Type1 /BaseFont /Long /ToUnicode '.$map.' 0 R >>');
        // Two codes, each giving a hundred bytes of text.
        $bytes = $pdf->page('BT /L 12 Tf 72 700 Td (AA) Tj ET', resources: ' /Font << /L '.$font.' 0 R >>')->bytes();

        self::assertSame(['text' => str_repeat('X', 200)], new DocumentImporter(limits: new Limits(textBytes: 202))->import($bytes, Format::Pdf)->document->blocks[0]->data);

        $this->expectExceptionObject(LimitExceeded::because('The pages of the PDF show more than 201 bytes of text.'));
        new DocumentImporter(limits: new Limits(textBytes: 201))->import($bytes, Format::Pdf);
    }

    public function testTheCodesOfALongStringAreReadOneAtATime(): void
    {
        $document = new PdfDocument(new Pdf()->page('')->bytes(), new Limits());
        $out = new Builder(new MediaFolder(), new SvgSanitizer());
        $content = new PdfContent($document, new PdfImages($document, $out), $out, 100, new PdfBudget(100, 1_000_000));
        $font = new PdfDictionary(['Font' => new PdfDictionary(['F' => new PdfDictionary(['Type' => new PdfName('Font'), 'Subtype' => new PdfName('Type1')])])]);
        memory_reset_peak_usage();
        $before = memory_get_usage();

        $runs = $content->page('BT /F 12 Tf ('.str_repeat('a', 300_000).') Tj ET', $font);

        self::assertSame(300_000, \strlen($runs[0]->text));
        // A list of every code, its text and its width took more than 100 MB.
        self::assertLessThan(20_000_000, memory_get_peak_usage() - $before);
    }

    public function testFormsThatDrawOneAnotherAreRefused(): void
    {
        $bytes = $this->bomb(10, 3);

        // 4 operators of the innermost form drawn 1 000 times, 10 for each of the 111 forms above it, 1 on the page.
        self::assertCount(1, new DocumentImporter(limits: new Limits(operations: 5_111))->import($bytes, Format::Pdf)->document->blocks);

        $this->expectExceptionObject(LimitExceeded::because('The PDF asks for more than 5110 operations to read its pages.'));
        new DocumentImporter(limits: new Limits(operations: 5_110))->import($bytes, Format::Pdf);
    }

    public function testTheOperationsOfEveryPageCount(): void
    {
        $pdf = new Pdf()->page('BT /F1 12 Tf 72 700 Td (One) Tj ET')->page('BT /F1 12 Tf 72 700 Td (Two) Tj ET')->bytes();

        self::assertCount(2, new DocumentImporter(limits: new Limits(operations: 10))->import($pdf, Format::Pdf)->document->blocks);

        $this->expectException(LimitExceeded::class);
        new DocumentImporter(limits: new Limits(operations: 9))->import($pdf, Format::Pdf);
    }

    public function testEachLinkCountsTheRunsItIsCheckedAgainst(): void
    {
        $link = '<< /Type /Annot /Subtype /Link /Rect [70 690 200 720] /A << /S /URI /URI (https://example.org) >> >>';
        $pdf = new Pdf();
        $first = $pdf->add($link);
        $second = $pdf->add($link);
        $bytes = $pdf->page('BT /F1 12 Tf 72 700 Td (One) Tj ( two) Tj ET', ' /Annots ['.$first.' 0 R '.$second.' 0 R]')->bytes();

        // 6 operators, then 2 runs for each of the two links.
        self::assertSame(['text' => '<a href="https://example.org">One two</a>'], new DocumentImporter(limits: new Limits(operations: 10))->import($bytes, Format::Pdf)->document->blocks[0]->data);

        $this->expectExceptionObject(LimitExceeded::because('The PDF asks for more than 9 operations to read its pages.'));
        new DocumentImporter(limits: new Limits(operations: 9))->import($bytes, Format::Pdf);
    }

    public function testALineOfManyRunsKeepsItsText(): void
    {
        $line = new PdfLine(0, 0.0, 100.0, new PdfRun('a', 0.0, 5.0, 100.0, 10.0));

        for ($index = 1; $index < 2_000; ++$index) {
            $line->add(new PdfRun(0 === $index % 2 ? 'a' : 'b', 5.0 * $index, 5.0 * $index + 5.0, 100.0, 10.0));
        }

        $line->add(new PdfRun('c', 20_000.0, 20_005.0, 100.0, 10.0));

        self::assertSame(str_repeat('ab', 1_000).' c', $line->text());
        self::assertCount(2_002, $line->runs);
    }

    private function bomb(int $times, int $levels): string
    {
        $pdf = new Pdf();
        $form = $pdf->add("<< /Type /XObject /Subtype /Form /BBox [0 0 10 10] /Length 30 >>\nstream\nBT /F1 12 Tf (a) Tj ET\nendstream");

        for ($level = 1; $level <= $levels; ++$level) {
            $content = str_repeat('/X Do ', $times);
            $form = $pdf->add('<< /Type /XObject /Subtype /Form /BBox [0 0 10 10] /Resources << /Font << /F1 3 0 R >> /XObject << /X '.$form.' 0 R >> >> /Length '.\strlen($content)." >>\nstream\n".$content."\nendstream");
        }

        return $pdf->page('/X Do', resources: ' /XObject << /X '.$form.' 0 R >>')->bytes();
    }
}
