<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit;

use Phil\DocumentPreview\Document;
use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Internal\ServedAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Document::class)]
#[CoversClass(InvalidDocument::class)]
#[CoversClass(ServedAddress::class)]
final class DocumentTest extends TestCase
{
    public function testADocumentKeepsWhatItIsGiven(): void
    {
        $document = new Document('https://cdn.example/talk.pdf', 'Slides', DocumentFormat::Pdf, 0);

        self::assertSame(['https://cdn.example/talk.pdf', 'Slides', DocumentFormat::Pdf, 0], [$document->url, $document->title, $document->format, $document->byteSize]);
        self::assertNull(new Document('/talk.pdf', 'Slides', DocumentFormat::Pdf)->byteSize);
        self::assertSame('HTTP://cdn.example/talk.pdf', new Document('HTTP://cdn.example/talk.pdf', 'Slides', DocumentFormat::Pdf)->url);
    }

    /**
     * @return iterable<string, array{string, string, ?int, string}>
     */
    public static function invalidDocuments(): iterable
    {
        yield 'a script address' => ['javascript:alert(1)', 'Slides', null, 'A document is served at an http(s) address or a path of the site; got "javascript:alert(1)".'];
        yield 'a data address' => ['data:application/pdf;base64,JVBERi0=', 'Slides', null, 'A document is served at an http(s) address or a path of the site; got "data:application/pdf;base64,JVBERi0=".'];
        yield 'an address of another scheme before an http one' => ['x https://cdn.example/talk.pdf', 'Slides', null, 'A document is served at an http(s) address or a path of the site; got "x https://cdn.example/talk.pdf".'];
        yield 'an address without a host' => ['https:///talk.pdf', 'Slides', null, 'A document is served at an http(s) address or a path of the site; got "https:///talk.pdf".'];
        yield 'a protocol-relative address' => ['//cdn.example/talk.pdf', 'Slides', null, 'A document is served at an http(s) address or a path of the site; got "//cdn.example/talk.pdf".'];
        yield 'a path that browsers read as another host' => ['/\cdn.example/talk.pdf', 'Slides', null, 'A document is served at an http(s) address or a path of the site; got "/\cdn.example/talk.pdf".'];
        yield 'a relative path' => ['talk.pdf', 'Slides', null, 'A document is served at an http(s) address or a path of the site; got "talk.pdf".'];
        yield 'an address with a fragment' => ['/talk.pdf#page=2', 'Slides', null, 'The preview writes the fragment of an address, so a document has none; got "/talk.pdf#page=2".'];
        yield 'a blank title' => ['/talk.pdf', " \t", null, 'A document has a title: it names the preview for screen readers.'];
        yield 'a negative size' => ['/talk.pdf', 'Slides', -1, "A document's size is not negative; got -1."];
    }

    #[DataProvider('invalidDocuments')]
    public function testADocumentThatCannotBePreviewedIsRefused(string $url, string $title, ?int $byteSize, string $reason): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs($reason);

        new Document($url, $title, DocumentFormat::Pdf, $byteSize);
    }
}
