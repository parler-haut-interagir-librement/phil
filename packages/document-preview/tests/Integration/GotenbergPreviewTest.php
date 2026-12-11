<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Integration;

use Override;
use Phil\DocumentPreview\Document;
use Phil\DocumentPreview\DocumentFormat;
use Phil\DocumentPreview\DocumentPreviewRenderer;
use Phil\DocumentPreview\FormatSniffer;
use Phil\DocumentPreview\Gotenberg\GotenbergPreviewGenerator;
use Phil\DocumentPreview\Preview\DocumentPreviews;
use Phil\DocumentPreview\Preview\FilesystemPreviewStore;
use Phil\DocumentPreview\Preview\ImageFormat;
use Phil\DocumentPreview\Preview\RenderedPage;
use Phil\DocumentPreview\Preview\ThumbnailOptions;
use Phil\DocumentPreview\PreviewAssets;
use Phil\DocumentPreview\Tests\Unit\Fixture\TemporaryDirectory;
use Phil\PagedMedia\Gotenberg\Gotenberg;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\HttpClient;

/**
 * The preview of a DOCX and of a PDF against a real Gotenberg 9, given by `PHIL_GOTENBERG_URL` (`phil-dev services`,
 * or `docker run --rm -p 3000:3000 gotenberg/gotenberg:9`); skipped without it.
 */
#[CoversNothing]
final class GotenbergPreviewTest extends TestCase
{
    private GotenbergPreviewGenerator $generator;

    private string $directory;

    #[Override]
    protected function setUp(): void
    {
        $url = getenv('PHIL_GOTENBERG_URL');
        if (!\is_string($url) || '' === $url) {
            self::markTestSkipped('PHIL_GOTENBERG_URL names no Gotenberg to test against.');
        }
        $this->generator = new GotenbergPreviewGenerator(new Gotenberg(HttpClient::create(), $url, timeout: 60));
        $this->directory = sys_get_temp_dir().'/document-preview-gotenberg-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    #[Override]
    protected function tearDown(): void
    {
        if (isset($this->directory)) {
            TemporaryDirectory::remove($this->directory);
        }
    }

    public function testADocxBecomesAPdfAndItsFirstPagesImages(): void
    {
        $preview = $this->generator->generate(__DIR__.'/Fixture/letter.docx', DocumentFormat::Docx, new ThumbnailOptions());

        self::assertGreaterThanOrEqual(3, $preview->pageCount);
        self::assertNotNull($preview->pdf);
        self::assertSame(DocumentFormat::Pdf, FormatSniffer::sniff('letter.pdf', $preview->pdf));
        self::assertSame([1, 2, 3], array_map(static fn (RenderedPage $page): int => $page->page, $preview->pages));
        self::assertSame(ImageFormat::Png, $preview->pages[0]->size->format);
        // A Letter page at 72 dpi.
        self::assertSame(612, $preview->pages[0]->size->width);
        self::assertSame(792, $preview->pages[0]->size->height);

        file_put_contents($this->directory.'/letter.pdf', $preview->pdf);
        $short = $this->generator->generate($this->directory.'/letter.pdf', DocumentFormat::Pdf, new ThumbnailOptions(ThumbnailOptions::MAX_PAGES, 36, ImageFormat::Jpeg, 60));

        self::assertNull($short->pdf);
        self::assertSame($preview->pageCount, $short->pageCount);
        self::assertCount($preview->pageCount, $short->pages);
        self::assertSame(ImageFormat::Jpeg, $short->pages[0]->size->format);
    }

    public function testAOnePagePdfGetsItsOnlyPage(): void
    {
        $preview = $this->generator->generate(__DIR__.'/Fixture/letter.docx', DocumentFormat::Docx, new ThumbnailOptions(1));
        file_put_contents($this->directory.'/first.pdf', (string) $preview->pdf);

        $single = $this->generator->generate($this->directory.'/first.pdf', DocumentFormat::Pdf, new ThumbnailOptions(1));

        self::assertCount(1, $single->pages);
    }

    public function testAPreviewIsKeptWithItsMediaAndRenderedFromTheStore(): void
    {
        $store = new FilesystemPreviewStore($this->directory.'/previews');
        $previews = new DocumentPreviews($this->generator, $store);

        $stored = $previews->preview('42', __DIR__.'/Fixture/letter.docx', DocumentFormat::Docx);
        $assets = PreviewAssets::of($stored, static fn (string $name): string => '/media/42/preview/'.$name);
        $html = new DocumentPreviewRenderer(null, '/assets/pdf.worker.min.mjs')->render(new Document('/media/42/letter.docx', 'Letter', DocumentFormat::Docx), 1, $assets);

        self::assertEquals($stored, $previews->kept('42', __DIR__.'/Fixture/letter.docx'));
        self::assertStringStartsWith('%PDF-', $store->read($stored->key, 'document.pdf'));
        self::assertStringContainsString('data="/media/42/preview/document.pdf"', $html);
        self::assertStringContainsString('<img src="/media/42/preview/page-3.png" alt="Page 3 of “Letter”" width="612" height="792"', $html);
    }
}
