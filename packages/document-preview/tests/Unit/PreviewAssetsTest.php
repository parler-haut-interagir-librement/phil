<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit;

use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Internal\ServedAddress;
use Phil\DocumentPreview\PageImage;
use Phil\DocumentPreview\Preview\GeneratedPreview;
use Phil\DocumentPreview\Preview\PreviewKey;
use Phil\DocumentPreview\Preview\RenderedPage;
use Phil\DocumentPreview\Preview\StoredPreview;
use Phil\DocumentPreview\PreviewAssets;
use Phil\DocumentPreview\Tests\Unit\Fixture\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PreviewAssets::class)]
#[CoversClass(PageImage::class)]
#[CoversClass(ServedAddress::class)]
#[CoversClass(InvalidDocument::class)]
final class PreviewAssetsTest extends TestCase
{
    public function testAKeptPreviewGetsTheAddressesTheApplicationServesItsFilesAt(): void
    {
        $stored = StoredPreview::named(new PreviewKey('42', str_repeat('a', 64), 'v'), new GeneratedPreview(3, '%PDF-1.7', [new RenderedPage(1, Images::png(60, 80)), new RenderedPage(2, Images::png(61, 81))]));

        $assets = PreviewAssets::of($stored, static fn (string $name): string => '/media/42/preview/'.$name);

        self::assertSame('/media/42/preview/document.pdf', $assets->pdfUrl);
        self::assertEquals([new PageImage('/media/42/preview/page-1.png', 1, 60, 80), new PageImage('/media/42/preview/page-2.png', 2, 61, 81)], $assets->pages);
    }

    public function testAPdfKeepsItsOwnAddress(): void
    {
        $stored = StoredPreview::named(new PreviewKey('42', str_repeat('a', 64), 'v'), new GeneratedPreview(1, null, []));

        self::assertEquals(new PreviewAssets(), PreviewAssets::of($stored, static fn (string $name): string => '/'.$name));
    }

    public function testPageImagesOutOfOrderAreRefused(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs('Page images are the first pages in order; page 2 comes where page 3 belongs.');

        new PreviewAssets(null, [new PageImage('/1.png', 1, 1, 1), new PageImage('/2.png', 2, 1, 1), new PageImage('/2b.png', 2, 1, 1)]);
    }

    public function testAConvertedPdfAtAScriptAddressIsRefused(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs('A converted PDF is served at an http(s) address or a path of the site; got "javascript:alert(1)".');

        new PreviewAssets('javascript:alert(1)');
    }

    public function testAConvertedPdfWithAFragmentIsRefused(): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs('The preview writes the fragment of an address, so a converted PDF has none; got "/a.pdf#page=1".');

        new PreviewAssets('/a.pdf#page=1');
    }

    /**
     * @return iterable<string, array{string, int, int, int, string}>
     */
    public static function invalidImages(): iterable
    {
        yield 'a data address' => ['data:image/png;base64,AA', 1, 1, 1, 'A page image is served at an http(s) address or a path of the site; got "data:image/png;base64,AA".'];
        yield 'a page before the first' => ['/0.png', 0, 1, 1, 'Pages count from 1; got page 0.'];
        yield 'no width' => ['/1.png', 1, 0, 1, 'A page image has a width and a height; got 0 by 1.'];
        yield 'no height' => ['/1.png', 1, 1, 0, 'A page image has a width and a height; got 1 by 0.'];
    }

    #[DataProvider('invalidImages')]
    public function testAPageImageThePageCannotShowIsRefused(string $url, int $page, int $width, int $height, string $reason): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs($reason);

        new PageImage($url, $page, $width, $height);
    }
}
