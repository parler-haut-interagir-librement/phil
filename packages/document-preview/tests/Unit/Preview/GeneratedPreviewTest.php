<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Preview;

use Phil\DocumentPreview\Exception\PreviewFailed;
use Phil\DocumentPreview\Preview\GeneratedPreview;
use Phil\DocumentPreview\Preview\ImageFormat;
use Phil\DocumentPreview\Preview\RenderedPage;
use Phil\DocumentPreview\Tests\Unit\Fixture\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(GeneratedPreview::class)]
#[CoversClass(RenderedPage::class)]
#[CoversClass(PreviewFailed::class)]
final class GeneratedPreviewTest extends TestCase
{
    public function testAPageImageKnowsItsSize(): void
    {
        $page = new RenderedPage(2, Images::jpeg(30, 40));

        self::assertSame(2, $page->page);
        self::assertSame(ImageFormat::Jpeg, $page->size->format);
        self::assertSame(30, $page->size->width);
        self::assertSame(40, $page->size->height);
    }

    public function testAPageBeforeTheFirstIsRefused(): void
    {
        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('Pages count from 1; got page 0.');

        new RenderedPage(0, Images::png(1, 1));
    }

    public function testBytesThatAreNoImageAreRefused(): void
    {
        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs('The image of page 1 is no PNG or JPEG image.');

        new RenderedPage(1, '<svg/>');
    }

    public function testAPreviewHoldsItsPdfAndItsFirstPagesInOrder(): void
    {
        $pages = [new RenderedPage(1, Images::png(1, 1)), new RenderedPage(2, Images::png(1, 1))];
        $preview = new GeneratedPreview(2, '%PDF-1.7', $pages);

        self::assertSame(2, $preview->pageCount);
        self::assertSame('%PDF-1.7', $preview->pdf);
        self::assertSame($pages, $preview->pages);
        self::assertSame([], new GeneratedPreview(1, null, [])->pages);
    }

    /**
     * @return iterable<string, array{int, string|null, list<int>, string}>
     */
    public static function invalidPreviews(): iterable
    {
        yield 'no page' => [0, null, [], 'A previewed document has a page at least; got 0.'];
        yield 'an empty PDF' => [1, '', [], 'The converted PDF is empty.'];
        yield 'pages out of order' => [3, null, [2, 1], 'Page images are the first pages in order, up to page 3; page 2 comes where page 1 belongs.'];
        yield 'a page twice' => [3, null, [1, 1], 'Page images are the first pages in order, up to page 3; page 1 comes where page 2 belongs.'];
        yield 'a page left out' => [3, null, [1, 3], 'Page images are the first pages in order, up to page 3; page 3 comes where page 2 belongs.'];
        yield 'a page past the last' => [1, null, [1, 2], 'Page images are the first pages in order, up to page 1; page 2 comes where page 2 belongs.'];
    }

    /**
     * @param list<int> $pages
     */
    #[DataProvider('invalidPreviews')]
    public function testAPreviewThatContradictsItselfIsRefused(int $pageCount, ?string $pdf, array $pages, string $reason): void
    {
        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs($reason);

        new GeneratedPreview($pageCount, $pdf, array_map(static fn (int $page): RenderedPage => new RenderedPage($page, Images::png(1, 1)), $pages));
    }
}
