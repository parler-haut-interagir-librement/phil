<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Tests\Unit;

use InvalidArgumentException;
use Phil\PdfWatermark\Edge;
use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Mark;
use Phil\PdfWatermark\Pdf\Dictionary;
use Phil\PdfWatermark\Pdf\Document;
use Phil\PdfWatermark\Pdf\Filters;
use Phil\PdfWatermark\Pdf\Name;
use Phil\PdfWatermark\Pdf\Page;
use Phil\PdfWatermark\Pdf\Parser;
use Phil\PdfWatermark\Pdf\Reference;
use Phil\PdfWatermark\Pdf\Stream;
use Phil\PdfWatermark\Pdf\Writer;
use Phil\PdfWatermark\Tests\Fixtures\PdfBuilder;
use Phil\PdfWatermark\Watermarker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Watermarker::class)]
#[CoversClass(Mark::class)]
#[CoversClass(Document::class)]
#[CoversClass(Page::class)]
#[CoversClass(Parser::class)]
#[CoversClass(Writer::class)]
#[CoversClass(Filters::class)]
#[CoversClass(Dictionary::class)]
#[CoversClass(UnreadablePdf::class)]
final class WatermarkerTest extends TestCase
{
    public function testEachPageGetsTheLineOverItsContent(): void
    {
        $original = PdfBuilder::pages(['BT (one) Tj ET', 'BT (two) Tj ET'])->table();
        $stamped = new Watermarker()->stamp($original, Mark::forBuyer('Zoé', 'A-1042'));
        $document = Document::read($stamped);

        self::assertSame($original, substr($stamped, 0, \strlen($original)));
        self::assertSame(['BT (one) Tj ET', 'BT (two) Tj ET'], array_map(static fn (Page $page): string => self::contents($document, $page)[1], $document->pages()));

        foreach ($document->pages() as $page) {
            [$open, , $stamp] = self::contents($document, $page);

            self::assertSame("q\n", $open);
            self::assertSame("\nQ\nq\n/Artifact <</Type /Pagination /Subtype /Watermark>> BDC\nBT\n/PhilWatermark 7 Tf\n0 Tr\n0.45 g\n1 0 0 1 18 18 Tm\n<5a6fe920b720412d31303432> Tj\nET\nEMC\nQ\n", $stamp);
        }

        $first = $document->pages()[0]->dictionary->get('Contents');
        $second = $document->pages()[1]->dictionary->get('Contents');
        self::assertIsArray($first);
        self::assertIsArray($second);
        self::assertEquals($first[2], $second[2], 'pages of the same geometry share one stamp');
    }

    public function testTheUpdateHoldsTheNewObjectsAndThePagesItChanges(): void
    {
        $original = PdfBuilder::pages(['A'])->table();
        $update = substr(new Watermarker()->stamp($original, Mark::of('x')), \strlen($original));

        self::assertMatchesRegularExpression('~^10 0 obj\n<</Type /Page /Parent 2 0 R /Contents \\[13 0 R 11 0 R 14 0 R\\] /Resources <</Font <</F1 3 0 R /PhilWatermark 12 0 R>>>>>>\nendobj\n12 0 obj\n<</Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding>>\nendobj\n13 0 obj\n<</Length 2>>\nstream\nq\n\nendstream\nendobj\n14 0 obj\n<</Length \\d+>>\nstream\n\nQ\n.*\nendstream\nendobj\n15 0 obj\n<</Watermark <feff0078>>>\nendobj\nxref\n10 1\n\\d{10} 00000 n\r\n12 4\n(\\d{10} 00000 n\r\n){4}trailer\n<</Root 1 0 R /Info 15 0 R /Prev \\d+ /Size 16>>\nstartxref\n\\d+\n%%EOF\n$~s', $update);
    }

    public function testTheFontOfTheMarkIsAStandardOneAddedToThePagesFonts(): void
    {
        $document = Document::read(new Watermarker()->stamp(PdfBuilder::pages(['A'])->table(), Mark::of('x')));
        $resources = $document->pages()[0]->dictionary->get('Resources');

        self::assertInstanceOf(Dictionary::class, $resources);
        $fonts = $resources->get('Font');
        self::assertInstanceOf(Dictionary::class, $fonts);
        self::assertEquals(new Reference(3, 0), $fonts->get('F1'));
        self::assertEquals(
            new Dictionary(['Type' => new Name('Font'), 'Subtype' => new Name('Type1'), 'BaseFont' => new Name('Helvetica'), 'Encoding' => new Name('WinAnsiEncoding')]),
            $document->resolve($fonts->get('PhilWatermark')),
        );
    }

    public function testTheMarkIsKeptInTheDocumentsInformation(): void
    {
        $pdf = PdfBuilder::pages(['A'])->add(20, '<< /Title (Book) >>')->trailer(' /Info 20 0 R /ID [<01> <02>]')->table();
        $document = Document::read(new Watermarker()->stamp($pdf, Mark::of('Zoé')));

        self::assertEquals(new Reference(20, 0), $document->trailer()->get('Info'));
        self::assertEquals(new Dictionary(['Title' => 'Book', 'Watermark' => "\xFE\xFF\x00Z\x00o\x00\xE9"]), $document->object(20));
        self::assertSame(["\x01", "\x02"], $document->trailer()->get('ID'));
    }

    public function testADocumentWithoutInformationGetsOne(): void
    {
        $document = Document::read(new Watermarker()->stamp(PdfBuilder::pages(['A'])->table(), Mark::of('Zoé')));

        self::assertEquals(new Reference(15, 0), $document->trailer()->get('Info'));
        self::assertEquals(new Dictionary(['Watermark' => "\xFE\xFF\x00Z\x00o\x00\xE9"]), $document->resolve($document->trailer()->get('Info')));
        self::assertFalse($document->trailer()->has('ID'));
    }

    public function testInformationThatIsNoDictionaryIsReplaced(): void
    {
        $pdf = PdfBuilder::pages(['A'])->trailer(' /Info << /Title (Book) >> /ID (no list)')->table();
        $document = Document::read(new Watermarker()->stamp($pdf, Mark::of('Zoé')));

        self::assertEquals(new Dictionary(['Title' => 'Book', 'Watermark' => "\xFE\xFF\x00Z\x00o\x00\xE9"]), $document->resolve($document->trailer()->get('Info')));
        self::assertFalse($document->trailer()->has('ID'));

        $pdf = PdfBuilder::pages(['A'])->add(20, '[1]')->trailer(' /Info 20 0 R')->table();
        $document = Document::read(new Watermarker()->stamp($pdf, Mark::of('Zoé')));

        self::assertEquals(new Dictionary(['Watermark' => "\xFE\xFF\x00Z\x00o\x00\xE9"]), $document->object(20));
    }

    public function testCompressedAndHybridFilesAreStamped(): void
    {
        $builder = PdfBuilder::pages(['A', 'B'])->pack(1, 2, 3, 10);

        foreach ([$builder->compressed(), $builder->compressed(hybrid: true)] as $pdf) {
            $document = Document::read(new Watermarker()->stamp($pdf, Mark::of('x')));

            self::assertCount(2, $document->pages());
            self::assertSame('A', self::contents($document, $document->pages()[0])[1]);
            self::assertSame('B', self::contents($document, $document->pages()[1])[1]);
        }
    }

    public function testTheSamePdfAndMarkGiveTheSameBytes(): void
    {
        $pdf = PdfBuilder::pages(['A'])->table();

        self::assertSame(new Watermarker()->stamp($pdf, Mark::of('x')), new Watermarker()->stamp($pdf, Mark::of('x')));
        self::assertNotSame(new Watermarker()->stamp($pdf, Mark::of('x')), new Watermarker()->stamp($pdf, Mark::of('y')));
    }

    public function testAStampedPdfCanBeStampedAgain(): void
    {
        $watermarker = new Watermarker();
        $twice = $watermarker->stamp($watermarker->stamp(PdfBuilder::pages(['A'])->table(), Mark::of('first')), Mark::of('second'));
        $document = Document::read($twice);
        $contents = self::contents($document, $document->pages()[0]);

        self::assertCount(5, $contents);
        self::assertStringContainsString('/PhilWatermark2 7 Tf', $contents[4]);
        self::assertStringContainsString('/PhilWatermark 7 Tf', $contents[3]);
    }

    #[TestWith([' /Rotate 0', '1 0 0 1 18 18'])]
    #[TestWith([' /Rotate 90', '0 1 -1 0 577 18'])]
    #[TestWith([' /Rotate 180', '-1 0 0 -1 577 824'])]
    #[TestWith([' /Rotate 270', '0 -1 1 0 18 824'])]
    #[TestWith([' /Rotate -90', '0 -1 1 0 18 824'])]
    #[TestWith([' /Rotate 450', '0 1 -1 0 577 18'])]
    #[TestWith([' /Rotate 45', '1 0 0 1 18 18'])]
    #[TestWith([' /Rotate 90.0', '1 0 0 1 18 18'])]
    #[TestWith([' /Rotate 20 0 R', '0 1 -1 0 577 18'])]
    public function testTheLineRunsAlongTheBottomEdgeAsTheReaderSeesIt(string $rotate, string $matrix): void
    {
        self::assertStringContainsString("\n".$matrix." Tm\n", $this->stamp($rotate));
    }

    #[TestWith([' /Rotate 0 /CropBox [10 20 300 400]', '1 0 0 1 28 375'])]
    #[TestWith([' /Rotate 90 /CropBox [10 20 300 400]', '0 1 -1 0 35 38'])]
    #[TestWith([' /Rotate 180 /CropBox [10 20 300 400]', '-1 0 0 -1 282 45'])]
    #[TestWith([' /Rotate 270 /CropBox [10 20 300 400]', '0 -1 1 0 275 382'])]
    #[TestWith([' /CropBox [10.123456 0 300 400]', '1 0 0 1 28.1235 375'])]
    #[TestWith([' /CropBox [(a) 0 300 400]', '1 0 0 1 18 817'])]
    #[TestWith([' /Rotate 0', '1 0 0 1 18 817'])]
    #[TestWith([' /Rotate 90', '0 1 -1 0 25 18'])]
    #[TestWith([' /Rotate 180', '-1 0 0 -1 577 25'])]
    #[TestWith([' /Rotate 270', '0 -1 1 0 570 824'])]
    public function testTheLineCanRunAlongTheTopEdge(string $rotate, string $matrix): void
    {
        self::assertStringContainsString("\n".$matrix." Tm\n", $this->stamp($rotate, edge: Edge::Top));
    }

    #[TestWith([' /CropBox [10 20 300 400]', '1 0 0 1 28 38'])]
    #[TestWith([' /CropBox [300 400 10 20]', '1 0 0 1 28 38'])]
    #[TestWith([' /MediaBox [10.5 20 300 400]', '1 0 0 1 28.5 38'])]
    #[TestWith([' /CropBox [0 0 (a) 1]', '1 0 0 1 18 18'])]
    #[TestWith([' /CropBox [0 0 1]', '1 0 0 1 18 18'])]
    #[TestWith([' /CropBox 21 0 R', '1 0 0 1 23 18'])]
    public function testTheLineIsSetInTheVisibleBox(string $box, string $matrix): void
    {
        self::assertStringContainsString("\n".$matrix." Tm\n", $this->stamp($box));
    }

    public function testAPageWithoutABoxIsAUsLetterPage(): void
    {
        $builder = new PdfBuilder()
            ->add(1, '<< /Type /Catalog /Pages 2 0 R >>')
            ->add(2, '<< /Type /Pages /Kids [3 0 R] >>')
            ->add(3, '<< /Type /Page >>');

        self::assertStringContainsString("\n1 0 0 1 18 767 Tm\n", $this->stampOf($builder->table(), new Watermarker(), Edge::Top));
        self::assertStringContainsString("\n1 0 0 1 18 18 Tm\n", $this->stampOf($builder->table(), new Watermarker()));
    }

    public function testTheSizeTheMarginAndTheGreyAreChosen(): void
    {
        $stamp = $this->stampOf(PdfBuilder::pages(['A'])->table(), new Watermarker(size: 12, margin: 36.5, grey: 0.0), Edge::Top);

        self::assertStringContainsString("/PhilWatermark 12 Tf\n0 Tr\n0 g\n1 0 0 1 36.5 793.5 Tm\n", $stamp);
    }

    #[TestWith([5, 0.0, 0.0])]
    #[TestWith([12, 144.0, 1.0])]
    public function testTheBoundsOfTheStyleAreAccepted(int $size, float $margin, float $grey): void
    {
        self::assertStringContainsString('/PhilWatermark '.$size.' Tf', $this->stampOf(PdfBuilder::pages(['A'])->table(), new Watermarker($size, $margin, $grey)));
    }

    #[TestWith([4, 18.0, 0.5])]
    #[TestWith([13, 18.0, 0.5])]
    #[TestWith([7, -0.1, 0.5])]
    #[TestWith([7, 144.1, 0.5])]
    #[TestWith([7, 18.0, -0.1])]
    #[TestWith([7, 18.0, 1.1])]
    public function testAStyleOutOfBoundsIsRefused(int $size, float $margin, float $grey): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIs('A watermark has a size of 5 to 12 points, a margin of 0 to 144 points and a grey from 0 to 1.');

        new Watermarker($size, $margin, $grey);
    }

    public function testInheritedResourcesAreCopiedToThePage(): void
    {
        $builder = PdfBuilder::pages(['A'], treeExtra: '')->add(2, '<< /Type /Pages /Kids [10 0 R] /Resources 20 0 R >>')->add(20, '<< /Font 21 0 R /XObject << /Im1 5 0 R >> >>')->add(21, '<< /PhilWatermark 3 0 R /PhilWatermark2 3 0 R >>');
        $document = Document::read(new Watermarker()->stamp($builder->table(), Mark::of('x')));
        $resources = $document->pages()[0]->dictionary->get('Resources');

        self::assertInstanceOf(Dictionary::class, $resources);
        self::assertEquals(new Dictionary(['Im1' => new Reference(5, 0)]), $resources->get('XObject'));
        $fonts = $resources->get('Font');
        self::assertInstanceOf(Dictionary::class, $fonts);
        self::assertSame(['PhilWatermark', 'PhilWatermark2', 'PhilWatermark3'], array_keys($fonts->entries));
        self::assertStringContainsString('/PhilWatermark3 7 Tf', self::contents($document, $document->pages()[0])[2]);
    }

    public function testAPageWithoutResourcesGetsTheFontAlone(): void
    {
        $builder = new PdfBuilder()
            ->add(1, '<< /Type /Catalog /Pages 2 0 R >>')
            ->add(2, '<< /Type /Pages /Kids [3 0 R] >>')
            ->add(3, '<< /Type /Page /Resources << /Font (none) >> >>')
            ->add(4, '<< /Type /Page /Resources [1] >>');
        $document = Document::read(new Watermarker()->stamp($builder->table(), Mark::of('x')));

        self::assertEquals(new Dictionary(['Font' => new Dictionary(['PhilWatermark' => new Reference(5, 0)])]), $document->pages()[0]->dictionary->get('Resources'));

        $document = Document::read(new Watermarker()->stamp(str_replace('[3 0 R]', '[4 0 R]', $builder->table()), Mark::of('x')));

        self::assertEquals(new Dictionary(['Font' => new Dictionary(['PhilWatermark' => new Reference(5, 0)])]), $document->pages()[0]->dictionary->get('Resources'));
    }

    public function testContentsKeptInAnArrayOrMissingAreKept(): void
    {
        $builder = new PdfBuilder()
            ->add(1, '<< /Type /Catalog /Pages 2 0 R >>')
            ->add(2, '<< /Type /Pages /Kids [3 0 R 4 0 R 5 0 R] >>')
            ->add(3, '<< /Type /Page /Contents [6 0 R 7 0 R] >>')
            ->add(4, '<< /Type /Page /Contents 8 0 R >>')
            ->add(5, '<< /Type /Page >>')
            ->add(6, PdfBuilder::stream('one'))
            ->add(7, PdfBuilder::stream('two'))
            ->add(8, '[7 0 R 6 0 R]');
        $document = Document::read(new Watermarker()->stamp($builder->table(), Mark::of('x')));
        [$first, $second, $third] = $document->pages();

        self::assertSame(['one', 'two'], \array_slice(self::contents($document, $first), 1, 2));
        self::assertSame(['two', 'one'], \array_slice(self::contents($document, $second), 1, 2));
        self::assertCount(2, self::contents($document, $third));
    }

    public function testAnEncryptedPdfIsRefused(): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it is encrypted.');

        new Watermarker()->stamp(PdfBuilder::pages(['A'])->trailer(' /Encrypt << /Filter /Standard >>')->table(), Mark::of('x'));
    }

    public function testAPdfWhoseUpdateDropsTheEncryptionIsRefused(): void
    {
        $pdf = PdfBuilder::pages(['A'])->trailer(' /Encrypt << /Filter /Standard >>')->table();
        $start = strrpos($pdf, 'startxref');
        self::assertIsInt($start);
        $xref = \strlen($pdf);
        $pdf .= "xref\n0 0\ntrailer << /Size 12 /Root 1 0 R /Prev ".(int) substr($pdf, $start + 9)." >>\nstartxref\n".$xref."\n%%EOF\n";

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it is encrypted.');

        new Watermarker()->stamp($pdf, Mark::of('x'));
    }

    public function testAPdfThatCanBeStampedPassesTheCheck(): void
    {
        $this->expectNotToPerformAssertions();

        new Watermarker()->check(PdfBuilder::pages(['A'])->table());
    }

    #[TestWith(['<html>', 'The PDF cannot be stamped: it is not a PDF.'])]
    #[TestWith(["%PDF-1.7\nstartxref\n9\n%%EOF", 'The PDF cannot be stamped: no object starts at offset 9.'])]
    public function testAPdfThatCannotBeStampedFailsTheCheck(string $pdf, string $reason): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs($reason);

        new Watermarker()->check($pdf);
    }

    public function testAnEncryptedPdfFailsTheCheck(): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it is encrypted.');

        new Watermarker()->check(PdfBuilder::pages(['A'])->trailer(' /Encrypt << /Filter /Standard >>')->table());
    }

    public function testAPdfWithoutPagesIsRefused(): void
    {
        $builder = new PdfBuilder()->add(1, '<< /Type /Catalog /Pages 2 0 R >>')->add(2, '<< /Type /Pages /Kids [] >>');

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it has no page.');

        new Watermarker()->stamp($builder->table(), Mark::of('x'));
    }

    public function testARootKeptInTheTrailerIsRefused(): void
    {
        $pdf = str_replace('/Root 1 0 R', '/Root << /Type /Catalog /Pages 2 0 R >>', PdfBuilder::pages(['A'])->table());

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it has no page.');

        new Watermarker()->stamp($pdf, Mark::of('x'));
    }

    public function testWhatIsNoPdfIsRefused(): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it is not a PDF.');

        new Watermarker()->stamp('<html>', Mark::of('x'));
    }

    /**
     * The stamp of the one page of an A4 document whose page has the extra entries given.
     */
    private function stamp(string $pageExtra, Edge $edge = Edge::Bottom): string
    {
        $builder = PdfBuilder::pages(['A'], $pageExtra)->add(20, '90')->add(21, '[5 0 300 400]');

        return $this->stampOf($builder->table(), new Watermarker(), $edge);
    }

    private function stampOf(string $pdf, Watermarker $watermarker, Edge $edge = Edge::Bottom): string
    {
        $document = Document::read($watermarker->stamp($pdf, Mark::of('x'), $edge));
        $contents = self::contents($document, $document->pages()[0]);

        $stamp = array_last($contents);
        self::assertIsString($stamp);

        return $stamp;
    }

    /**
     * The decoded content streams of the page.
     *
     * @return list<string>
     */
    private static function contents(Document $document, Page $page): array
    {
        $contents = $page->dictionary->get('Contents');
        self::assertIsArray($contents);

        return array_values(array_map(static function (mixed $reference) use ($document): string {
            $stream = $document->resolve($reference);
            self::assertInstanceOf(Stream::class, $stream);

            return $stream->data;
        }, $contents));
    }
}
