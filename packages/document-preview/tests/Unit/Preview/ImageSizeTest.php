<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Preview;

use Phil\DocumentPreview\Preview\ImageFormat;
use Phil\DocumentPreview\Preview\ImageSize;
use Phil\DocumentPreview\Tests\Unit\Fixture\Images;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ImageSize::class)]
#[CoversClass(ImageFormat::class)]
final class ImageSizeTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ImageFormat, int, int}>
     */
    public static function images(): iterable
    {
        yield 'a PNG' => [Images::png(595, 842), ImageFormat::Png, 595, 842];
        yield 'a PNG of one pixel' => [Images::png(1, 1), ImageFormat::Png, 1, 1];
        yield 'a PNG cut right after its size' => [substr(Images::png(4, 5), 0, 24), ImageFormat::Png, 4, 5];
        yield 'a baseline JPEG' => [Images::jpeg(612, 792), ImageFormat::Jpeg, 612, 792];
        yield 'a progressive JPEG' => [Images::jpeg(300, 200, 0xC2), ImageFormat::Jpeg, 300, 200];
        yield 'a JPEG of the last frame marker' => [Images::jpeg(3, 4, 0xCF), ImageFormat::Jpeg, 3, 4];
        yield 'a JPEG of one pixel' => [Images::jpeg(1, 1), ImageFormat::Jpeg, 1, 1];
        yield 'a JPEG with Huffman tables before its frame' => [Images::jpeg(10, 20, 0xC0, Images::segment(0xC4, "\0\0\0\0")), ImageFormat::Jpeg, 10, 20];
        yield 'a JPEG with the reserved C8 marker before its frame' => [Images::jpeg(10, 20, 0xC1, Images::segment(0xC8, "\0\0\0\0")), ImageFormat::Jpeg, 10, 20];
        yield 'a JPEG with arithmetic tables before its frame' => [Images::jpeg(10, 20, 0xC0, Images::segment(0xCC, "\0\0\0\0")), ImageFormat::Jpeg, 10, 20];
        yield 'a JPEG with fill bytes before a marker' => [Images::jpeg(7, 8, 0xC0, "\xFF\xFF"), ImageFormat::Jpeg, 7, 8];
        yield 'a JPEG with markers that stand alone' => [Images::jpeg(7, 8, 0xC0, "\xFF\x01\xFF\xD0\xFF\xD7"), ImageFormat::Jpeg, 7, 8];
        yield 'a JPEG with an empty segment before its frame' => [Images::jpeg(7, 8, 0xC0, "\xFF\xE1\x00\x02"), ImageFormat::Jpeg, 7, 8];
        yield 'a JPEG whose frame ends the file' => [substr(Images::jpeg(5, 6), 0, -4), ImageFormat::Jpeg, 5, 6];
    }

    #[DataProvider('images')]
    public function testTheSizeOfAPngOrAJpegIsReadFromItsHeader(string $bytes, ImageFormat $format, int $width, int $height): void
    {
        $size = ImageSize::read($bytes);

        self::assertNotNull($size);
        self::assertSame($format, $size->format);
        self::assertSame($width, $size->width);
        self::assertSame($height, $size->height);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notImages(): iterable
    {
        yield 'nothing' => [''];
        yield 'a GIF' => ['GIF89a'.pack('vv', 10, 10)];
        yield 'a PNG cut before its size' => [substr(Images::png(10, 10), 0, 23)];
        yield 'a PNG whose first chunk is not IHDR' => [str_replace('IHDR', 'IDAT', Images::png(10, 10))];
        yield 'a PNG of no width' => [Images::png(0, 10)];
        yield 'a PNG of no height' => [Images::png(10, 0)];
        yield 'a JPEG of no width' => [Images::jpeg(0, 10)];
        yield 'a JPEG of no height' => [Images::jpeg(10, 0)];
        yield 'a JPEG start marker alone' => ["\xFF\xD8"];
        yield 'a JPEG without a frame' => ["\xFF\xD8".Images::segment(0xE0, 'JFIF')];
        yield 'a JPEG whose segment does not start with a marker' => ["\xFF\xD8\x00\xC0\x00\x11"];
        yield 'a JPEG cut inside its frame' => [substr(Images::jpeg(5, 6), 0, -7)];
        yield 'a JPEG cut inside the width of its frame' => [substr(Images::jpeg(5, 6), 0, -5)];
        yield 'a JPEG cut inside a length field' => ["\xFF\xD8\xFF\xE0\x00"];
        yield 'a JPEG whose frame lacks its marker byte' => ["\xFF\xD8\x00".substr(Images::segment(0xC0, "\x08".pack('nn', 6, 5)."\x03\x01\x22\x00"), 1)];
        yield 'a JPEG whose segment of one byte points inside its length' => ["\xFF\xD8\xFF\xE0\x00\x01\xFF\xC0"];
        yield 'a JPEG whose segment is shorter than its length field' => ["\xFF\xD8\xFF\xE0\x00\x01\xFF\xC0\x00\x11\x08\x00\x01\x00\x01"];
        yield 'a JPEG whose start of scan comes before any frame' => ["\xFF\xD8".Images::segment(0xDA, "\0\0").'entropy-coded data'];
    }

    #[DataProvider('notImages')]
    public function testAnythingElseHasNoSize(string $bytes): void
    {
        self::assertNull(ImageSize::read($bytes));
    }

    public function testEachFormatHasItsMediaTypeAndExtension(): void
    {
        self::assertSame('image/png', ImageFormat::Png->mediaType());
        self::assertSame('png', ImageFormat::Png->extension());
        self::assertSame('image/jpeg', ImageFormat::Jpeg->mediaType());
        self::assertSame('jpg', ImageFormat::Jpeg->extension());
    }
}
