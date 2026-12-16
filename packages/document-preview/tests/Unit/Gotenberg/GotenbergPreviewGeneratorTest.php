<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Gotenberg;

use Closure;
use LogicException;
use Override;
use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\Exception\PreviewFailed;
use Phil\DocumentPreview\Gotenberg\GotenbergPreviewGenerator;
use Phil\DocumentPreview\Preview\ImageFormat;
use Phil\DocumentPreview\Preview\RenderedPage;
use Phil\DocumentPreview\Preview\ThumbnailOptions;
use Phil\DocumentPreview\Tests\Unit\Fixture\Images;
use Phil\PagedMedia\Gotenberg\Gotenberg;
use Phil\PagedMedia\Gotenberg\LibreOffice\LibreOfficeOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Symfony\Contracts\HttpClient\ResponseInterface;
use Symfony\Contracts\HttpClient\ResponseStreamInterface;
use ZipArchive;

#[CoversClass(GotenbergPreviewGenerator::class)]
#[CoversClass(PreviewFailed::class)]
final class GotenbergPreviewGeneratorTest extends TestCase
{
    private string $file;

    /** @var list<array{string, string}> the route and the body of each request */
    private array $requests = [];

    #[Override]
    protected function setUp(): void
    {
        $this->file = (string) tempnam(sys_get_temp_dir(), 'gotenberg');
        file_put_contents($this->file, 'PK the document');
    }

    #[Override]
    protected function tearDown(): void
    {
        @unlink($this->file);
    }

    public function testADocxIsConvertedCountedThenItsFirstPagesDrawn(): void
    {
        $generator = $this->generator([
            new MockResponse('%PDF-1.7 converted', ['response_headers' => ['content-type' => 'application/pdf']]),
            $this->info(4),
            new MockResponse($this->zip(['document_2.png' => Images::png(61, 81), 'document_1.png' => Images::png(60, 80), 'document_3.png' => Images::png(62, 82)]), ['response_headers' => ['content-type' => 'application/zip']]),
        ], new LibreOfficeOptions(landscape: true));

        $preview = $generator->generate($this->file, DocumentFormat::Docx, new ThumbnailOptions());

        self::assertSame(4, $preview->pageCount);
        self::assertSame('%PDF-1.7 converted', $preview->pdf);
        self::assertSame([1, 2, 3], array_map(static fn (RenderedPage $page): int => $page->page, $preview->pages));
        self::assertSame([60, 61, 62], array_map(static fn (RenderedPage $page): int => $page->size->width, $preview->pages));
        self::assertSame(['/forms/libreoffice/convert', '/forms/pdf/info', '/forms/pdf/pipe'], array_column($this->requests, 0));
        self::assertStringContainsString('filename="document.docx"', $this->requests[0][1]);
        self::assertStringContainsString('name="landscape"', $this->requests[0][1]);
        self::assertStringContainsString('%PDF-1.7 converted', $this->requests[1][1]);
        self::assertStringContainsString('filename="document.pdf"', $this->requests[1][1]);
        self::assertStringContainsString('{"op":"render","pages":"1-3","dpi":72,"format":"png"}', $this->requests[2][1]);
    }

    public function testAPdfIsDrawnAsItIsAndAShortOneGetsEveryPage(): void
    {
        $generator = $this->generator([
            $this->info(1),
            new MockResponse(Images::jpeg(30, 40), ['response_headers' => ['content-type' => 'image/jpeg', 'content-disposition' => 'attachment; filename="document_1.jpeg"']]),
        ]);

        $preview = $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions(5, 96, ImageFormat::Jpeg, 70));

        self::assertSame(1, $preview->pageCount);
        self::assertNull($preview->pdf);
        self::assertCount(1, $preview->pages);
        self::assertSame(ImageFormat::Jpeg, $preview->pages[0]->size->format);
        self::assertSame(['/forms/pdf/info', '/forms/pdf/pipe'], array_column($this->requests, 0));
        self::assertStringContainsString('PK the document', $this->requests[0][1]);
        self::assertStringContainsString('{"op":"render","pages":"1-1","dpi":96,"format":"jpeg","quality":70}', $this->requests[1][1]);
    }

    public function testADocumentWithoutAPageHasNoPreview(): void
    {
        $generator = $this->generator([$this->info(0)]);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs(\sprintf('The document "%s" has no page to preview.', $this->file));

        $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());
    }

    public function testAnAnswerWithoutAnyDocumentHasNoPreview(): void
    {
        $generator = $this->generator([new MockResponse('{}', ['response_headers' => ['content-type' => 'application/json']])]);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs(\sprintf('The document "%s" has no page to preview.', $this->file));

        $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());
    }

    public function testAFailureOfGotenbergBecomesAFailedPreview(): void
    {
        $generator = $this->generator([new MockResponse('LibreOffice failed', ['http_code' => 400])]);

        try {
            $generator->generate($this->file, DocumentFormat::Odt, new ThumbnailOptions());
            self::fail('The preview should have failed.');
        } catch (PreviewFailed $previewFailed) {
            self::assertStringStartsWith(\sprintf('Gotenberg could not preview "%s": ', $this->file), $previewFailed->getMessage());
            self::assertNotNull($previewFailed->getPrevious());
        }
    }

    public function testAPageLeftOutOfTheZipIsRefused(): void
    {
        $generator = $this->generator([
            self::info(3),
            new MockResponse(self::zip(['document_1.png' => Images::png(1, 1), 'document_3.png' => Images::png(1, 1)]), ['response_headers' => ['content-type' => 'application/zip']]),
        ]);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('Gotenberg left page 2 out of its answer.');

        $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());
    }

    public function testImagesOfAnotherFormatAreRefused(): void
    {
        $generator = $this->generator([
            self::info(2),
            new MockResponse(self::zip(['document_1.png' => Images::png(1, 1), 'document_2.png' => Images::png(1, 1)]), ['response_headers' => ['content-type' => 'application/zip']]),
        ]);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('Gotenberg left page 1 out of its answer.');

        $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions(format: ImageFormat::Jpeg));
    }

    public function testAnImageOfAnotherNameIsRefused(): void
    {
        $generator = $this->generator([self::info(1), new MockResponse(Images::png(1, 1), ['response_headers' => ['content-type' => 'image/png', 'content-disposition' => 'attachment; filename="other_1.png"']])]);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('Gotenberg left page 1 out of its answer.');

        $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());
    }

    public function testAnImageWithoutANameIsRefused(): void
    {
        $generator = $this->generator([self::info(1), new MockResponse(Images::png(1, 1), ['response_headers' => ['content-type' => 'image/png']])]);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('Gotenberg left page 1 out of its answer.');

        $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());
    }

    public function testASingleImageWhereSeveralPagesWereDrawnIsRefused(): void
    {
        $generator = $this->generator([self::info(2), new MockResponse(Images::png(1, 1), ['response_headers' => ['content-type' => 'image/png', 'content-disposition' => 'attachment; filename="document_1.png"']])]);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('Gotenberg left page 2 out of its answer.');

        $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());
    }

    public function testAZipThatCannotBeOpenedIsRefused(): void
    {
        $generator = $this->generator([$this->info(2), new MockResponse('not a zip', ['response_headers' => ['content-type' => 'application/zip']])]);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('Gotenberg answered with a ZIP that cannot be opened.');

        $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());
    }

    public function testTheTemporaryCopyOfTheZipIsRemoved(): void
    {
        $before = $this->temporaryCopies();
        $generator = $this->generator([
            $this->info(2),
            new MockResponse($this->zip(['document_1.png' => Images::png(1, 1), 'document_2.png' => Images::png(1, 1)]), ['response_headers' => ['content-type' => 'application/zip']]),
        ]);

        $generator->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());

        self::assertSame($before, $this->temporaryCopies());
    }

    public function testTheTemporaryCopyOfTheZipIsPrivateWhateverTheUmask(): void
    {
        $responses = [
            $this->info(2),
            new MockResponse($this->zip(['document_1.png' => Images::png(1, 1), 'document_2.png' => Images::png(1, 1)]), ['response_headers' => ['content-type' => 'application/zip']]),
        ];
        $before = $this->temporaryCopies();
        $modes = [];
        // The modes are read while the answer is streamed to the copy, before its first bytes.
        $client = new readonly class(new MockHttpClient(static function () use (&$responses): MockResponse {
            return array_shift($responses) ?? throw new LogicException('No answer left.');
        }), function () use ($before, &$modes): void {
            foreach (array_diff($this->temporaryCopies(), $before) as $copy) {
                $modes[] = fileperms($copy) & 0o777;
            }
        }) implements HttpClientInterface {
            public function __construct(private HttpClientInterface $client, private Closure $streaming)
            {
            }

            /**
             * @param array<mixed> $options
             */
            #[Override]
            public function request(string $method, string $url, array $options = []): ResponseInterface
            {
                return $this->client->request($method, $url, $options);
            }

            #[Override]
            public function stream(iterable|ResponseInterface $responses, ?float $timeout = null): ResponseStreamInterface
            {
                ($this->streaming)();

                return $this->client->stream($responses, $timeout);
            }

            /**
             * @param array<mixed> $options
             */
            #[Override]
            public function withOptions(array $options): static
            {
                return $this;
            }
        };
        $umask = umask(0);

        try {
            new GotenbergPreviewGenerator(new Gotenberg($client, 'http://gotenberg:3000'))->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());
        } finally {
            umask($umask);
        }

        self::assertSame([0o600], $modes);
    }

    public function testADocumentThatCannotBeReadIsNeverSent(): void
    {
        $generator = $this->generator([]);

        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('Gotenberg could not preview "/nowhere/letter.docx": The file "/nowhere/letter.docx" cannot be read.');

        $generator->generate('/nowhere/letter.docx', DocumentFormat::Docx, new ThumbnailOptions());
    }

    public function testADirectoryIsNeverSent(): void
    {
        $this->expectException(PreviewFailed::class);

        $this->generator([])->generate(sys_get_temp_dir(), DocumentFormat::Pdf, new ThumbnailOptions());
    }

    public function testAnUnreadableDocumentIsNeverSent(): void
    {
        chmod($this->file, 0o200);

        try {
            $this->expectException(PreviewFailed::class);

            $this->generator([])->generate($this->file, DocumentFormat::Pdf, new ThumbnailOptions());
        } finally {
            chmod($this->file, 0o600);
        }
    }

    /**
     * @param list<MockResponse> $responses
     */
    private function generator(array $responses, LibreOfficeOptions $conversion = new LibreOfficeOptions()): GotenbergPreviewGenerator
    {
        $client = new MockHttpClient(function (string $method, string $url, array $options) use (&$responses): MockResponse {
            $this->requests[] = [(string) parse_url($url, \PHP_URL_PATH), $this->drain($options['body'] ?? '')];

            return array_shift($responses) ?? throw new LogicException('No answer left for '.$url);
        });

        return new GotenbergPreviewGenerator(new Gotenberg($client, 'http://gotenberg:3000'), $conversion);
    }

    private function drain(mixed $body): string
    {
        if (!$body instanceof Closure) {
            return \is_string($body) ? $body : '';
        }
        $content = '';
        while (\is_string($chunk = $body(16_384)) && '' !== $chunk) {
            $content .= $chunk;
        }

        return $content;
    }

    /**
     * @return list<string>
     */
    private function temporaryCopies(): array
    {
        $copies = glob(sys_get_temp_dir().'/document-preview-*');

        return false === $copies ? [] : $copies;
    }

    private function info(int $pages): MockResponse
    {
        return new MockResponse(
            json_encode(['document.pdf' => ['pages' => $pages, 'version' => '1.7', 'encrypted' => false, 'tagged' => false, 'linearized' => false, 'formFields' => false, 'signed' => false]], \JSON_THROW_ON_ERROR),
            ['response_headers' => ['content-type' => 'application/json']],
        );
    }

    /**
     * @param array<string, string> $entries
     */
    private function zip(array $entries): string
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'zip');
        $archive = new ZipArchive();
        $archive->open($file, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $bytes) {
            $archive->addFromString($name, $bytes);
        }
        $archive->close();
        $zip = (string) file_get_contents($file);
        unlink($file);

        return $zip;
    }
}
