<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Preview;

use Phil\DocumentPreview\Exception\PreviewFailed;
use Phil\DocumentPreview\Preview\GeneratedPreview;
use Phil\DocumentPreview\Preview\ImageFormat;
use Phil\DocumentPreview\Preview\PreviewKey;
use Phil\DocumentPreview\Preview\RenderedPage;
use Phil\DocumentPreview\Preview\StoredPreview;
use Phil\DocumentPreview\Preview\Thumbnail;
use Phil\DocumentPreview\Tests\Unit\Fixture\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(StoredPreview::class)]
#[CoversClass(Thumbnail::class)]
#[CoversClass(PreviewFailed::class)]
final class StoredPreviewTest extends TestCase
{
    public function testAConvertedDocumentKeepsItsPdfAndItsPagesUnderFixedNames(): void
    {
        $generated = new GeneratedPreview(4, '%PDF-1.7', [new RenderedPage(1, Images::png(60, 80)), new RenderedPage(2, Images::jpeg(61, 81))]);
        $stored = StoredPreview::named($this->key(), $generated);

        self::assertSame(4, $stored->pageCount);
        self::assertSame('document.pdf', $stored->pdf);
        self::assertEquals([new Thumbnail(1, 'page-1.png', ImageFormat::Png, 60, 80), new Thumbnail(2, 'page-2.jpg', ImageFormat::Jpeg, 61, 81)], $stored->pages);
        self::assertSame(['document.pdf' => '%PDF-1.7', 'page-1.png' => Images::png(60, 80), 'page-2.jpg' => Images::jpeg(61, 81)], StoredPreview::files($generated));
    }

    public function testAPdfKeepsItsPagesAlone(): void
    {
        $generated = new GeneratedPreview(1, null, [new RenderedPage(1, Images::png(6, 8))]);

        self::assertNull(StoredPreview::named($this->key(), $generated)->pdf);
        self::assertSame(['page-1.png'], array_keys(StoredPreview::files($generated)));
    }

    public function testAPreviewHoldsItsOwnFilesAlone(): void
    {
        $stored = StoredPreview::named($this->key(), new GeneratedPreview(2, '%PDF-1.7', [new RenderedPage(1, Images::png(6, 8))]));

        self::assertTrue($stored->holds('document.pdf'));
        self::assertTrue($stored->holds('page-1.png'));
        self::assertFalse($stored->holds('page-2.png'));
        self::assertFalse($stored->holds('manifest.json'));
        self::assertFalse($stored->holds('../document.pdf'));
        self::assertFalse(StoredPreview::named($this->key(), new GeneratedPreview(1, null, []))->holds('document.pdf'));
    }

    public function testADescriptionReadsBackAsThePreviewItDescribes(): void
    {
        $stored = StoredPreview::named($this->key(), new GeneratedPreview(9, '%PDF-1.7', [new RenderedPage(1, Images::png(60, 80)), new RenderedPage(2, Images::jpeg(6, 8))]));

        self::assertSame(
            ['pageCount' => 9, 'pdf' => 'document.pdf', 'pages' => [
                ['page' => 1, 'name' => 'page-1.png', 'format' => 'png', 'width' => 60, 'height' => 80],
                ['page' => 2, 'name' => 'page-2.jpg', 'format' => 'jpeg', 'width' => 6, 'height' => 8],
            ]],
            $stored->toArray(),
        );
        self::assertEquals($stored, StoredPreview::fromArray($this->key(), $stored->toArray()));
        self::assertEquals(new StoredPreview($this->key(), 1, null, []), StoredPreview::fromArray($this->key(), ['pageCount' => 1, 'pdf' => null, 'pages' => []]));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function damaged(): iterable
    {
        $page = ['page' => 1, 'name' => 'page-1.png', 'format' => 'png', 'width' => 6, 'height' => 8];
        $valid = ['pageCount' => 2, 'pdf' => 'document.pdf', 'pages' => [$page]];
        yield 'not an object' => ['preview'];
        yield 'no page count' => [array_diff_key($valid, ['pageCount' => 0])];
        yield 'a page count in text' => [['pageCount' => '2'] + $valid];
        yield 'no PDF entry' => [array_diff_key($valid, ['pdf' => 0])];
        yield 'a PDF of another name' => [['pdf' => '../secret.pdf'] + $valid];
        yield 'no pages' => [array_diff_key($valid, ['pages' => 0])];
        yield 'pages as a map' => [['pages' => ['a' => $page]] + $valid];
        yield 'a page that is no object' => [['pages' => ['page-1.png']] + $valid];
        yield 'a page without its number' => [['pages' => [array_diff_key($page, ['page' => 0])]] + $valid];
        yield 'a page without its format' => [['pages' => [array_diff_key($page, ['format' => 0])]] + $valid];
        yield 'a page without its width' => [['pages' => [array_diff_key($page, ['width' => 0])]] + $valid];
        yield 'a page without its height' => [['pages' => [array_diff_key($page, ['height' => 0])]] + $valid];
        yield 'a page of an unknown format' => [['pages' => [['format' => 'gif'] + $page]] + $valid];
        yield 'a page of another name' => [['pages' => [['name' => '../../etc/passwd'] + $page]] + $valid];
        yield 'a page without its name' => [['pages' => [array_diff_key($page, ['name' => 0])]] + $valid];
        yield 'a page named after another format' => [['pages' => [['name' => 'page-1.jpg'] + $page]] + $valid];
    }

    #[DataProvider('damaged')]
    public function testADescriptionOfAnotherShapeIsDamaged(mixed $data): void
    {
        $this->expectException(PreviewFailed::class);
        $this->expectExceptionMessageIs(\sprintf('The preview "%s" of the media "media" is damaged.', $this->key()->name()));

        StoredPreview::fromArray($this->key(), $data);
    }

    private function key(): PreviewKey
    {
        return new PreviewKey('media', str_repeat('a', 64), 'v');
    }
}
