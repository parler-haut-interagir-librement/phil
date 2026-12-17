<?php

declare(strict_types=1);

namespace Phil\PdfWatermark\Tests\Unit\Pdf;

use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Pdf\Dictionary;
use Phil\PdfWatermark\Pdf\Document;
use Phil\PdfWatermark\Pdf\Filters;
use Phil\PdfWatermark\Pdf\Name;
use Phil\PdfWatermark\Pdf\Page;
use Phil\PdfWatermark\Pdf\Parser;
use Phil\PdfWatermark\Pdf\Reference;
use Phil\PdfWatermark\Pdf\Stream;
use Phil\PdfWatermark\Tests\Fixtures\PdfBuilder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

#[CoversClass(Document::class)]
#[CoversClass(Page::class)]
#[CoversClass(Parser::class)]
#[CoversClass(Filters::class)]
#[CoversClass(Dictionary::class)]
#[CoversClass(UnreadablePdf::class)]
final class DocumentTest extends TestCase
{
    public function testAClassicTableIsRead(): void
    {
        $document = Document::read(PdfBuilder::pages(['A', 'B'])->table());

        self::assertFalse($document->usesXrefStream());
        self::assertSame(14, $document->size());
        self::assertEquals(new Reference(1, 0), $document->trailer()->get('Root'));
        self::assertCount(2, $document->pages());
        self::assertEquals(new Stream(new Dictionary(['Length' => 1]), 'B'), $document->object(13));
        self::assertNull($document->object(4), 'a free entry');
        self::assertNull($document->object(99), 'an object no entry names');
    }

    #[TestWith([1])]
    #[TestWith([10])]
    #[TestWith([12])]
    public function testACrossReferenceStreamWithObjectStreamsIsRead(int $predictor): void
    {
        $pdf = PdfBuilder::pages(['A', 'B'])->pack(1, 2, 3, 10)->compressed(predictor: $predictor);
        $document = Document::read($pdf);

        self::assertTrue($document->usesXrefStream());
        self::assertSame(16, $document->size());
        self::assertSame(strrpos($pdf, '15 0 obj'), $document->startxref());
        self::assertCount(2, $document->pages());
        self::assertTrue($document->pages()[0]->dictionary->is('Type', 'Page'));
        self::assertEquals(new Dictionary(['Type' => new Name('Font'), 'Subtype' => new Name('Type1'), 'BaseFont' => new Name('Times-Roman')]), $document->object(3));
    }

    public function testAHybridFileReadsBothItsTableAndItsStream(): void
    {
        $document = Document::read(PdfBuilder::pages(['A'])->pack(1, 2)->compressed(hybrid: true));

        self::assertFalse($document->usesXrefStream());
        self::assertCount(1, $document->pages());
        self::assertInstanceOf(Dictionary::class, $document->object(2));
    }

    public function testTheNewestUpdateOfAnObjectWins(): void
    {
        $pdf = PdfBuilder::pages(['A'])->table();
        $previous = $this->previous($pdf);
        $offset = \strlen($pdf);
        $pdf .= "11 0 obj\n".PdfBuilder::stream('new')."\nendobj\n";
        $xref = \strlen($pdf);
        $pdf .= "xref\n11 1\n".\sprintf('%010d', $offset)." 00000 n\r\n3 1\n0000000000 00001 f\r\ntrailer << /Size 13 /Root 1 0 R /Prev ".$previous." >>\nstartxref\n".$xref."\n%%EOF\n";

        $document = Document::read($pdf);

        self::assertSame($xref, $document->startxref());
        self::assertEquals(new Stream(new Dictionary(['Length' => 3]), 'new'), $document->object(11));
        self::assertNull($document->object(3), 'freed by the update');
        self::assertInstanceOf(Dictionary::class, $document->object(2), 'kept from the original');
    }

    public function testAnUpdateThatDropsTheEncryptionLeavesTheDocumentEncrypted(): void
    {
        $pdf = PdfBuilder::pages(['A'])->trailer(' /Encrypt << /Filter /Standard >>')->table();
        $xref = \strlen($pdf);
        $pdf .= "xref\n0 0\ntrailer << /Size 12 /Root 1 0 R /Prev ".$this->previous($pdf)." >>\nstartxref\n".$xref."\n%%EOF\n";

        self::assertFalse(Document::read($pdf)->trailer()->has('Encrypt'));
        self::assertTrue(Document::read($pdf)->isEncrypted());
        self::assertFalse(Document::read(PdfBuilder::pages(['A'])->table())->isEncrypted());
    }

    public function testTheEncryptionOfAHybridFileIsReadInItsTableOrItsStream(): void
    {
        $encrypted = PdfBuilder::pages(['A'])->pack(1, 2)->trailer(' /Encrypt << /Filter /Standard >>')->compressed(hybrid: true);
        $table = strrpos($encrypted, 'trailer');
        self::assertIsInt($table);
        $inStreamOnly = substr($encrypted, 0, $table).str_replace(' /Encrypt << /Filter /Standard >>', '', substr($encrypted, $table));
        $plain = PdfBuilder::pages(['A'])->pack(1, 2)->compressed(hybrid: true);
        $table = strrpos($plain, 'trailer');
        self::assertIsInt($table);
        $inTableOnly = substr($plain, 0, $table).str_replace(' >>', ' /Encrypt 5 0 R >>', substr($plain, $table));

        self::assertTrue(Document::read($encrypted)->isEncrypted());
        self::assertTrue(Document::read($inStreamOnly)->isEncrypted());
        self::assertTrue(Document::read($inTableOnly)->isEncrypted());
        self::assertFalse(Document::read($plain)->isEncrypted());
        self::assertCount(1, Document::read($inTableOnly)->pages(), 'the stream of the hybrid file is read all the same');
    }

    public function testThePdfHeaderIsLookedForInTheFirstKilobyte(): void
    {
        $pdf = static fn (int $spaces): string => new PdfBuilder(str_repeat(' ', $spaces)."%PDF-1.7\n")
            ->add(1, '<< /Type /Catalog /Pages 2 0 R >>')
            ->add(2, '<< /Type /Pages /Kids [3 0 R] >>')
            ->add(3, '<< /Type /Page >>')
            ->table();

        self::assertCount(1, Document::read($pdf(1019))->pages());

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it is not a PDF.');

        Document::read($pdf(1020));
    }

    #[TestWith(["%PDF-1.7\n1 0 obj 1 endobj"])]
    #[TestWith(["%PDF-1.7\nstartxref\n%%EOF"])]
    public function testAFileWithoutStartxrefIsRefused(string $pdf): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it has no startxref.');

        Document::read($pdf);
    }

    public function testSectionsThatGoRoundInCirclesAreRefused(): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: its cross-reference sections go round in circles.');

        Document::read("%PDF-1.7\nxref\n0 0\ntrailer << /Prev 9 >>\nstartxref\n9\n%%EOF");
    }

    public function testAFileReads1024SectionsAtMost(): void
    {
        self::assertCount(1, Document::read($this->chained(1023))->pages());

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: its cross-reference sections go round in circles.');

        Document::read($this->chained(1024));
    }

    #[TestWith(["xref\n0\ntrailer <<>>", 'a cross-reference table is damaged.'])]
    #[TestWith(["xref\n0 1\n0000000000 65535 x\ntrailer <<>>", 'a cross-reference table is damaged.'])]
    #[TestWith(["xref\n0 1\n0000000000\ntrailer <<>>", 'a cross-reference table is damaged.'])]
    #[TestWith(["xref\n0 1\n0000000000 65535\ntrailer <<>>", 'a cross-reference table is damaged.'])]
    #[TestWith(["xref\n0 0\ntrailer [1]", 'its trailer is not a dictionary.'])]
    #[TestWith(['1 0 obj << /Type /XRef >> endobj', 'no cross-reference starts at offset 9.'])]
    #[TestWith(["1 0 obj << /Type /Catalog >>\nstream\nendstream endobj", 'no cross-reference starts at offset 9.'])]
    public function testADamagedTableIsRefused(string $section, string $reason): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: '.$reason);

        Document::read("%PDF-1.7\n".$section."\nstartxref\n9\n%%EOF");
    }

    #[TestWith(['/W [1 2]', 'a cross-reference stream has damaged widths.'])]
    #[TestWith(['/W [1 2 9]', 'a cross-reference stream has damaged widths.'])]
    #[TestWith(['/W [1 -1 1]', 'a cross-reference stream has damaged widths.'])]
    #[TestWith(['/W [1 (2) 1]', 'a cross-reference stream has damaged widths.'])]
    #[TestWith(['/W 3', 'a cross-reference stream has damaged widths.'])]
    #[TestWith(['/W [0 0 0] /Size 1', 'a cross-reference stream has damaged rows.'])]
    #[TestWith(['/W [1 2 1] /Index [0]', 'a cross-reference stream has damaged rows.'])]
    #[TestWith(['/W [1 2 1] /Index 0', 'a cross-reference stream has damaged rows.'])]
    #[TestWith(['/W [1 2 1]', 'a cross-reference stream has damaged rows.'])]
    #[TestWith(['/W [1 2 1] /Index [0 2]', 'a cross-reference stream has damaged rows.'])]
    #[TestWith(['/W [1 2 1] /Index [-1 1]', 'a cross-reference stream has damaged rows.'])]
    #[TestWith(['/W [1 2 1] /Index [0 -1]', 'a cross-reference stream has damaged rows.'])]
    #[TestWith(['/W [1 2 1] /Index [0 (1)]', 'a cross-reference stream has damaged rows.'])]
    public function testADamagedCrossReferenceStreamIsRefused(string $entries, string $reason): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: '.$reason);

        Document::read("%PDF-1.7\n1 0 obj\n".PdfBuilder::stream("\x01\x00\x09\x00", ' /Type /XRef '.$entries)."\nendobj\nstartxref\n9\n%%EOF");
    }

    public function testCrossReferenceStreamRowsAreReadWithTheirWidths(): void
    {
        // Object 1 at offset 9, written with no kind (kind 1 by default), a two-byte offset and no generation.
        $document = Document::read("%PDF-1.7\n1 0 obj\n".PdfBuilder::stream("\x00\x09", ' /Type /XRef /W [0 2 0] /Index [1 1 9 0]')."\nendobj\nstartxref\n9\n%%EOF");

        self::assertInstanceOf(Stream::class, $document->object(1));
        self::assertSame(2, $document->size());

        // Eight-byte offsets; object 5 of a kind no reader knows, left out; object 6 free.
        $rows = "\x01\x00\x00\x00\x00\x00\x00\x00\x09\x00\xFF\x00\x00\x00\x00\x00\x00\x00\x09\x00\x00\x00\x00\x00\x00\x00\x00\x00\x09\x00";
        $document = Document::read("%PDF-1.7\n1 0 obj\n".PdfBuilder::stream($rows, ' /Type /XRef /W [1 8 1] /Index [1 1 9 0 5 2]')."\nendobj\nstartxref\n9\n%%EOF");

        self::assertInstanceOf(Stream::class, $document->object(1));
        self::assertNull($document->object(5));
        self::assertNull($document->object(6));
        self::assertSame(7, $document->size());
    }

    public function testAnObjectAtTheWrongOffsetIsRefused(): void
    {
        $pdf = PdfBuilder::pages(['A'])->table();
        $document = Document::read(str_replace('3 0 obj', '4 0 obj', $pdf));

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: object 3 is not at the offset its cross-reference gives.');

        $document->object(3);
    }

    public function testAnObjectIsReadOnce(): void
    {
        $document = Document::read(PdfBuilder::pages(['A'])->table());

        self::assertSame($document->object(1), $document->object(1));
        self::assertSame($document->pages()[0]->dictionary, $document->pages()[0]->dictionary);
    }

    public function testAnObjectThatNeedsItselfIsRefused(): void
    {
        $document = Document::read(PdfBuilder::pages(['A'])->add(11, "<< /Length 11 0 R >>\nstream\nA\nendstream")->table());

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: object 11 needs itself to be read.');

        $document->object(11);
    }

    public function testAnObjectReadAfterAFailureIsReadAgain(): void
    {
        $document = Document::read(str_replace('3 0 obj', '4 0 obj', PdfBuilder::pages(['A'])->table()));

        try {
            $document->object(3);
            self::fail('Object 3 is not at its offset.');
        } catch (UnreadablePdf) {
        }

        $this->expectExceptionMessageIs('The PDF cannot be stamped: object 3 is not at the offset its cross-reference gives.');

        $document->object(3);
    }

    public function testStartxrefMayBeFollowedByItsOffsetAtOnce(): void
    {
        self::assertCount(1, Document::read(str_replace("startxref\n", 'startxref', PdfBuilder::pages(['A'])->table()))->pages());
    }

    public function testReferencesAreFollowedUpTo32Hops(): void
    {
        $builder = PdfBuilder::pages(['A']);

        for ($number = 20; $number < 52; ++$number) {
            $builder->add($number, ($number + 1).' 0 R');
        }

        $builder->add(52, '(end)');
        $document = Document::read($builder->table());

        self::assertSame('end', $document->resolve(new Reference(21, 0)));
        self::assertSame(7, $document->resolve(7));

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: its references go round in circles.');

        $document->resolve(new Reference(20, 0));
    }

    public function testAnObjectStreamInsideAnotherIsRefused(): void
    {
        // Object 1 is in object stream 2, itself in object stream 5.
        $rows = "\x01\x00\x09\x00\x02\x00\x02\x00\x02\x00\x05\x00";
        $document = Document::read("%PDF-1.7\n1 0 obj\n".PdfBuilder::stream($rows, ' /Type /XRef /W [1 2 1] /Size 3')."\nendobj\nstartxref\n9\n%%EOF");

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: an object stream is inside another one.');

        $document->object(1);
    }

    #[TestWith(["<< /Length 3 /N 1 >>\nstream\n2 0\nendstream"])]
    #[TestWith(["<< /Length 3 /First 4 >>\nstream\n2 0\nendstream"])]
    #[TestWith(['<< /N 1 /First 4 >>'])]
    public function testAContainerThatIsNoObjectStreamIsRefused(string $container): void
    {
        $document = $this->withObjectStream($container);

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: object 3 is not an object stream.');

        $document->object(2);
    }

    public function testAnObjectStreamWithADamagedHeaderIsRefused(): void
    {
        $document = $this->withObjectStream("<< /Length 4 /N 2 /First 4 >>\nstream\n2 0 \nendstream");

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: object stream 3 has a damaged header.');

        $document->object(2);
    }

    public function testAnObjectStreamWithAnObjectButNotItsOffsetIsRefused(): void
    {
        $document = $this->withObjectStream("<< /Length 2 /N 1 /First 2 >>\nstream\n2 \nendstream");

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: object stream 3 has a damaged header.');

        $document->object(2);
    }

    public function testAnObjectMissingFromItsObjectStreamIsRefused(): void
    {
        $document = $this->withObjectStream("<< /Length 7 /N 1 /First 4 >>\nstream\n5 0 (x)\nendstream");

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: object 2 is not in object stream 3 at index 7.');

        $document->object(2);
    }

    public function testAnObjectStreamIsDecodedOnceForAllItsObjects(): void
    {
        $document = $this->withObjectStream("<< /Length 15 /N 2 /First 8 >>\nstream\n2 0 4 3 (x)(yz)\nendstream");

        self::assertSame('x', $document->object(2));
        self::assertSame('yz', $document->object(4));
    }

    public function testThePageTreeIsWalkedInOrderWithWhatEachPageInherits(): void
    {
        $builder = new PdfBuilder()
            ->add(1, '<< /Type /Catalog /Pages 2 0 R >>')
            ->add(2, '<< /Type /Pages /Kids [3 0 R 6 0 R] /Rotate 90 /MediaBox [0 0 100 100] /Resources 9 0 R >>')
            ->add(3, '<< /Type /Pages /Kids [4 0 R 5 0 R] /Rotate 180 /CropBox [1 1 9 9] >>')
            ->add(4, '<< /Type /Page /MediaBox [0 0 50 50] >>')
            ->add(5, '<< /Kids 7 0 R >>')
            ->add(6, '<< /Resources << >> >>')
            ->add(7, '8')
            ->add(9, '<< /Font << >> >>');
        $pages = Document::read($builder->table())->pages();

        self::assertSame([4, 5, 6], array_map(static fn (Page $page): int => $page->reference->number, $pages));
        self::assertSame(180, $pages[0]->attribute('Rotate'));
        self::assertEquals([0, 0, 50, 50], $pages[0]->attribute('MediaBox'));
        self::assertEquals([1, 1, 9, 9], $pages[1]->attribute('CropBox'));
        self::assertEquals(new Reference(9, 0), $pages[1]->attribute('Resources'));
        self::assertSame(90, $pages[2]->attribute('Rotate'));
        self::assertNull($pages[2]->attribute('CropBox'));
        self::assertEquals(new Dictionary(), $pages[2]->attribute('Resources'));
    }

    public function testKidsKeptApartAreFollowed(): void
    {
        $builder = new PdfBuilder()
            ->add(1, '<< /Type /Catalog /Pages 2 0 R >>')
            ->add(2, '<< /Type /Pages /Kids 3 0 R >>')
            ->add(3, '[4 0 R]')
            ->add(4, '<< /Type /Page >>');

        self::assertCount(1, Document::read($builder->table())->pages());
    }

    #[TestWith(['<< /Type /Catalog >>', 'it has no page tree.'])]
    #[TestWith(['<< /Type /Catalog /Pages << /Kids [] >> >>', 'it has no page tree.'])]
    #[TestWith(['[1]', 'it has no page tree.'])]
    #[TestWith(['<< /Pages 2 0 R >>', 'object 2 of the page tree is not a dictionary.'])]
    #[TestWith(['<< /Pages 3 0 R >>', 'a node of its page tree has no kids.'])]
    #[TestWith(['<< /Pages 4 0 R >>', 'its page tree names a page that is not an indirect object.'])]
    #[TestWith(['<< /Pages 5 0 R >>', 'its page tree goes round in circles or too deep.'])]
    public function testADamagedPageTreeIsRefused(string $catalog, string $reason): void
    {
        $builder = new PdfBuilder()
            ->add(1, $catalog)
            ->add(2, '[1]')
            ->add(3, '<< /Type /Pages >>')
            ->add(4, '<< /Type /Pages /Kids [<< /Type /Page >>] >>')
            ->add(5, '<< /Type /Pages /Kids [6 0 R] >>')
            ->add(6, '<< /Type /Pages /Kids [5 0 R] >>');

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: '.$reason);

        Document::read($builder->table())->pages();
    }

    public function testThePageTreeIs64LevelsDeepAtMost(): void
    {
        self::assertCount(1, Document::read($this->deep(64))->pages());

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: its page tree goes round in circles or too deep.');

        Document::read($this->deep(65))->pages();
    }

    public function testADocumentHasAMostPages(): void
    {
        self::assertSame(100_000, Document::MAX_PAGES);
        self::assertCount(3, Document::read($this->many(3), 3)->pages());

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it has more than 3 pages.');

        Document::read($this->many(4), 3)->pages();
    }

    public function testTheCrossReferenceEntriesOfAllSectionsShareOneBudget(): void
    {
        self::assertSame(500_000, Document::MAX_ENTRIES);

        // 14 entries in the table of the classic file; 18 in the hybrid file, its table and its stream together.
        $classic = PdfBuilder::pages(['A', 'B'])->table();
        $hybrid = PdfBuilder::pages(['A'])->pack(1, 2)->compressed(hybrid: true);

        self::assertCount(2, Document::read($classic, maxEntries: 14)->pages());
        self::assertCount(1, Document::read($hybrid, maxEntries: 18)->pages());

        foreach ([[$classic, 13], [$hybrid, 17]] as [$pdf, $maxEntries]) {
            try {
                Document::read($pdf, maxEntries: $maxEntries);
                self::fail('Too many entries were read.');
            } catch (UnreadablePdf $unreadable) {
                self::assertSame(\sprintf('The PDF cannot be stamped: it has more than %d cross-reference entries.', $maxEntries), $unreadable->getMessage());
            }
        }
    }

    public function testEntriesAreCountedBeforeTheyAreKept(): void
    {
        // A table that announces more entries than the budget is refused before its first entry is read.
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it has more than 500000 cross-reference entries.');

        Document::read("%PDF-1.7\nxref\n0 500001\ntrailer <<>>\nstartxref\n9\n%%EOF");
    }

    public function testRowsOfOneByteCannotFillMemory(): void
    {
        // 600,000 free entries of one byte each, a few hundred bytes once compressed: they were all kept.
        $rows = (string) gzcompress(str_repeat("\x00", 600_000));
        $pdf = "%PDF-1.7\n1 0 obj\n".PdfBuilder::stream($rows, ' /Type /XRef /W [1 0 0] /Size 600000 /Filter /FlateDecode')."\nendobj\nstartxref\n9\n%%EOF";

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it has more than 500000 cross-reference entries.');

        Document::read($pdf);
    }

    #[TestWith(["xref\n8388608 1\n0000000000 00000 f\r\ntrailer <<>>"])]
    #[TestWith(["xref\n99999999999999999999 1\n0000000000 00000 f\r\ntrailer <<>>"])]
    #[TestWith(["1 0 obj\n<< /Type /XRef /W [1 0 0] /Index [8388608 1] /Length 1 >>\nstream\n\x00\nendstream\nendobj"])]
    public function testObjectsAreNumberedUpTo8388607(string $section): void
    {
        self::assertSame(8_388_607, Document::MAX_OBJECT_NUMBER);
        self::assertSame(8_388_608, Document::read("%PDF-1.7\nxref\n8388607 1\n0000000000 00000 f\r\ntrailer <<>>\nstartxref\n9\n%%EOF")->size());
        self::assertSame(8_388_608, Document::read("%PDF-1.7\nxref\n0 0\ntrailer << /Size 8388608 >>\nstartxref\n9\n%%EOF")->size());

        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it numbers its objects past 8388607.');

        Document::read("%PDF-1.7\n".$section."\nstartxref\n9\n%%EOF");
    }

    #[TestWith([8_388_609])]
    #[TestWith(['99999999999999999999'])]
    public function testASizePastTheLastObjectNumberIsRefused(int|string $size): void
    {
        $this->expectException(UnreadablePdf::class);
        $this->expectExceptionMessageIs('The PDF cannot be stamped: it numbers its objects past 8388607.');

        Document::read("%PDF-1.7\nxref\n0 0\ntrailer << /Size ".$size." >>\nstartxref\n9\n%%EOF")->size();
    }

    public function testTheSizeIsTheTrailersOrPastTheLastObject(): void
    {
        self::assertSame(14, Document::read(str_replace('/Size 14', '/Size 3', PdfBuilder::pages(['A', 'B'])->table()))->size());
        self::assertSame(40, Document::read(str_replace('/Size 14', '/Size 40', PdfBuilder::pages(['A', 'B'])->table()))->size());
        self::assertSame(14, Document::read(str_replace('/Size 14', '/Size (40)', PdfBuilder::pages(['A', 'B'])->table()))->size());
        self::assertSame(0, Document::read("%PDF-1.7\nxref\ntrailer <<>>\nstartxref\n9\n%%EOF")->size());
        self::assertSame(0, Document::read("%PDF-1.7\nxref\ntrailer << /Size -5 >>\nstartxref\n9\n%%EOF")->size());
    }

    /**
     * The offset the last startxref of the file gives.
     */
    private function previous(string $pdf): int
    {
        $at = strrpos($pdf, 'startxref');
        self::assertIsInt($at);

        return (int) substr($pdf, $at + 10);
    }

    /**
     * A file of one page, updated `$updates` times by empty sections.
     */
    private function chained(int $updates): string
    {
        $pdf = PdfBuilder::pages(['A'])->table();

        for ($i = 0; $i < $updates; ++$i) {
            $previous = $this->previous($pdf);
            $xref = \strlen($pdf);
            $pdf .= "xref\ntrailer << /Size 12 /Root 1 0 R /Prev ".$previous." >>\nstartxref\n".$xref."\n%%EOF\n";
        }

        return $pdf;
    }

    /**
     * A file whose object 2 is in object stream 3.
     */
    private function withObjectStream(string $container): Document
    {
        $prefix = "%PDF-1.7\n";
        $body = '3 0 obj '.$container." endobj\n";
        $xref = \strlen($prefix.$body);
        $rows = "\x00\x00\x00\x00\x00\x00\x00\x00\x02\x00\x03\x07\x01\x00\x09\x00\x02\x00\x03\x01\x01".pack('n', $xref)."\x00";
        $body .= "5 0 obj\n".PdfBuilder::stream($rows, ' /Type /XRef /W [1 2 1] /Size 6')."\nendobj\n";

        return Document::read($prefix.$body.'startxref '.$xref);
    }

    /**
     * A file whose one page is `$levels` nodes under the root of the page tree.
     */
    private function deep(int $levels): string
    {
        $builder = new PdfBuilder()->add(1, '<< /Type /Catalog /Pages 2 0 R >>');

        for ($level = 0; $level < $levels; ++$level) {
            $builder->add(2 + $level, '<< /Type /Pages /Kids ['.(3 + $level).' 0 R] >>');
        }

        return $builder->add(2 + $levels, '<< /Type /Page >>')->table();
    }

    private function many(int $pages): string
    {
        $builder = new PdfBuilder()->add(1, '<< /Type /Catalog /Pages 2 0 R >>');
        $builder->add(2, '<< /Type /Pages /Kids ['.implode(' ', array_map(static fn (int $page): string => $page.' 0 R', range(3, $pages + 2))).'] >>');

        for ($page = 3; $page < $pages + 3; ++$page) {
            $builder->add($page, '<< /Type /Page >>');
        }

        return $builder->table();
    }
}
