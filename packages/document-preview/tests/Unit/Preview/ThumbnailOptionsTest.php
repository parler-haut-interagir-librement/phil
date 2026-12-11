<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Preview;

use Phil\DocumentPreview\Exception\InvalidDocument;
use Phil\DocumentPreview\Preview\ImageFormat;
use Phil\DocumentPreview\Preview\ThumbnailOptions;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ThumbnailOptions::class)]
#[CoversClass(InvalidDocument::class)]
final class ThumbnailOptionsTest extends TestCase
{
    public function testThreePagesAreDrawnAsPngAt72DpiByDefault(): void
    {
        $options = new ThumbnailOptions();

        self::assertSame(3, $options->pages);
        self::assertSame(72, $options->dpi);
        self::assertSame(ImageFormat::Png, $options->format);
        self::assertNull($options->quality);
        self::assertSame('3p-72dpi-png', $options->variant());
    }

    public function testTheVariantTellsEveryOptionApart(): void
    {
        self::assertSame('1p-1dpi-jpeg', new ThumbnailOptions(1, 1, ImageFormat::Jpeg)->variant());
        self::assertSame('20p-150dpi-jpeg100', new ThumbnailOptions(ThumbnailOptions::MAX_PAGES, 150, ImageFormat::Jpeg, 100)->variant());
        self::assertSame('3p-72dpi-jpeg1', new ThumbnailOptions(format: ImageFormat::Jpeg, quality: 1)->variant());
    }

    /**
     * @return iterable<string, array{int, int, ImageFormat, int|null, string}>
     */
    public static function invalidOptions(): iterable
    {
        yield 'no page' => [0, 72, ImageFormat::Png, null, 'A preview draws from 1 to 20 pages; got 0.'];
        yield 'too many pages' => [21, 72, ImageFormat::Png, null, 'A preview draws from 1 to 20 pages; got 21.'];
        yield 'no resolution' => [3, 0, ImageFormat::Png, null, 'Pages are drawn at 1 dpi or more; got 0.'];
        yield 'a quality for PNG' => [3, 72, ImageFormat::Png, 80, 'A quality, from 1 to 100, goes with JPEG only; got 80 for Png.'];
        yield 'a quality below 1' => [3, 72, ImageFormat::Jpeg, 0, 'A quality, from 1 to 100, goes with JPEG only; got 0 for Jpeg.'];
        yield 'a quality above 100' => [3, 72, ImageFormat::Jpeg, 101, 'A quality, from 1 to 100, goes with JPEG only; got 101 for Jpeg.'];
    }

    #[DataProvider('invalidOptions')]
    public function testOptionsOutOfRangeAreRefused(int $pages, int $dpi, ImageFormat $format, ?int $quality, string $reason): void
    {
        $this->expectException(InvalidDocument::class);
        $this->expectExceptionMessageIs($reason);

        new ThumbnailOptions($pages, $dpi, $format, $quality);
    }
}
