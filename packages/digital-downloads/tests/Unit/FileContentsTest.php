<?php

declare(strict_types=1);

namespace Phil\DigitalDownloads\Tests\Unit;

use DateTimeImmutable;
use Override;
use Phil\DigitalDownloads\Contract\FileReader;
use Phil\DigitalDownloads\Delivery;
use Phil\DigitalDownloads\Entitlement;
use Phil\DigitalDownloads\FileContents;
use Phil\DigitalDownloads\Tests\Fixtures\Books;
use Phil\PdfWatermark\Exception\UnreadablePdf;
use Phil\PdfWatermark\Mark;
use Phil\PdfWatermark\Watermarker;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(FileContents::class)]
final class FileContentsTest extends TestCase
{
    private const array OBJECTS = [
        '<</Type /Catalog /Pages 2 0 R>>',
        '<</Type /Pages /Kids [3 0 R] /Count 1>>',
        '<</Type /Page /Parent 2 0 R /MediaBox [0 0 200 200]>>',
    ];

    public function testAFileWithoutAMarkIsServedAsStored(): void
    {
        self::assertSame('stored bytes', $this->contents()->of($this->delivery(null)));
    }

    public function testAFileWithAMarkIsStamped(): void
    {
        $mark = Mark::forBuyer('Zoé', 'o1');
        $pdf = $this->pdf();
        $stamped = $this->contents($pdf)->of($this->delivery($mark));

        self::assertSame(new Watermarker()->stamp($pdf, $mark), $stamped);
        self::assertStringStartsWith("%PDF-1.4\n1 0 obj", $stamped);
        self::assertGreaterThan(\strlen($pdf), \strlen($stamped));
    }

    public function testTheWatermarkerIsChosen(): void
    {
        $mark = Mark::of('Zoé');
        $pdf = $this->pdf();

        self::assertSame(new Watermarker(size: 10)->stamp($pdf, $mark), new FileContents($this->reader($pdf), new Watermarker(size: 10))->of($this->delivery($mark)));
    }

    #[TestWith(['stored bytes', 'The PDF cannot be stamped: it is not a PDF.'])]
    #[TestWith(['ENCRYPTED', 'The PDF cannot be stamped: it is encrypted.'])]
    public function testAPdfThatCannotBeStampedIsRefusedRatherThanServedWithoutItsMark(string $bytes, string $reason): void
    {
        $bytes = 'ENCRYPTED' === $bytes ? str_replace('/Root 1 0 R>>', '/Root 1 0 R /Encrypt <</Filter /Standard>>>>', $this->pdf()) : $bytes;

        $this->expectExceptionObject(UnreadablePdf::because(substr($reason, \strlen('The PDF cannot be stamped: '))));

        $this->contents($bytes)->of($this->delivery(Mark::of('Zoé')));
    }

    private function pdf(): string
    {
        $pdf = "%PDF-1.4\n";
        $table = "xref\n0 4\n0000000000 65535 f\r\n";

        foreach (self::OBJECTS as $index => $object) {
            $table .= \sprintf("%010d 00000 n\r\n", \strlen($pdf));
            $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
        }

        return $pdf.$table."trailer\n<</Size 4 /Root 1 0 R>>\nstartxref\n".\strlen($pdf)."\n%%EOF\n";
    }

    private function contents(string $bytes = 'stored bytes'): FileContents
    {
        return new FileContents($this->reader($bytes));
    }

    private function reader(string $bytes): FileReader
    {
        return new readonly class($bytes) implements FileReader {
            public function __construct(private string $bytes)
            {
            }

            #[Override]
            public function read(string $key): string
            {
                return 'books/guide-1.pdf' === $key ? $this->bytes : throw new RuntimeException('No such key.');
            }
        };
    }

    private function delivery(?Mark $mark): Delivery
    {
        $guide = Books::guide();

        return new Delivery(new Entitlement('e1', 'zoe@example.org', 'o1', 'guide', ['book'], null, new DateTimeImmutable()), $guide->files[0], Books::pdf(), $mark);
    }
}
