<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Application\Xmp;

use GdImage;
use Phil\MediaBundle\Application\Xmp\AvifXmp;
use Phil\MediaBundle\Application\Xmp\Bytes;
use Phil\MediaBundle\Application\Xmp\GifMetadata;
use Phil\MediaBundle\Application\Xmp\IsoBoxes;
use Phil\MediaBundle\Application\Xmp\ItemLocations;
use Phil\MediaBundle\Application\Xmp\JpegXmp;
use Phil\MediaBundle\Application\Xmp\PngXmp;
use Phil\MediaBundle\Application\Xmp\PublicOriginal;
use Phil\MediaBundle\Application\Xmp\WebpXmp;
use Phil\MediaBundle\Tests\Unit\Fixtures\Heif;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\Metadata;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PublicOriginal::class)]
#[CoversClass(JpegXmp::class)]
#[CoversClass(PngXmp::class)]
#[CoversClass(WebpXmp::class)]
#[CoversClass(AvifXmp::class)]
#[CoversClass(GifMetadata::class)]
#[CoversClass(Bytes::class)]
#[CoversClass(IsoBoxes::class)]
#[CoversClass(ItemLocations::class)]
final class PublicOriginalTest extends TestCase
{
    public function testAJpegLosesItsGpsItsThumbnailsAndEverythingAfterItsEnd(): void
    {
        $jpeg = Images::jpeg(20, 10);
        // The EXIF of a camera: a GPS position, then IFD1, whose thumbnail is a JPEG image of its own.
        $exif = Metadata::exifWithGps().Metadata::jpegSegment(0xE1, "Exif\0\0MM\0*IFD1-THUMBNAIL\xFF\xD8\xFF\xD9");
        $jfif = Metadata::jpegSegment(0xE0, "JFIF\0\x01\x02\x01\0\x48\0\x48\x01\x01JFIF-THUMB");
        $tagged = "\xFF\xD8".$jfif
            .Metadata::jpegSegment(0xE0, "JFXX\0\x10THUMB")
            .$exif
            .Metadata::jpegSegment(0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta>XMP-SECRET</x:xmpmeta>")
            .Metadata::jpegSegment(0xE2, "ICC_PROFILE\0\x01\x01profile")
            .Metadata::jpegSegment(0xE2, "MPF\0MM\0*secondary")
            .Metadata::jpegSegment(0xE2, "FPXR\0thumbnail")
            .Metadata::jpegSegment(0xEB, 'JP-C2PA')
            .Metadata::jpegSegment(0xED, 'Photoshop 3.0 IPTC-SECRET')
            .Metadata::jpegSegment(0xEE, "Adobe\0\x64\0\0\0\0\x01")
            .Metadata::jpegSegment(0xEF, 'APP15-SECRET')
            .Metadata::jpegSegment(0xFE, 'COMMENT-SECRET')
            .substr($jpeg, 20)
            ."\xFF\xD8".Metadata::exifWithGps()."\xFF\xD9TRAILER";

        $stripped = PublicOriginal::strip($tagged, 'image/jpeg');

        self::assertIsString($stripped);
        foreach (['Exif', 'IFD1', 'THUMB', 'XMP-SECRET', 'MPF', 'FPXR', 'C2PA', 'IPTC', 'APP15', 'COMMENT', 'TRAILER'] as $gone) {
            self::assertStringNotContainsString($gone, $stripped);
        }

        self::assertSame([0xE0, 0xE2, 0xEE], \array_slice(Metadata::jpegSegments($stripped), 0, 3));
        self::assertSame(array_values(array_filter(Metadata::jpegSegments($jpeg), static fn (int $marker): bool => $marker < 0xE0 || ($marker > 0xEF && 0xFE !== $marker))), \array_slice(Metadata::jpegSegments($stripped), 3));
        self::assertSame("\xFF\xD8\xFF\xE0\x00\x10JFIF\0\x01\x02\x01\0\x48\0\x48\0\0", substr($stripped, 0, 20));
        self::assertStringEndsWith("\xFF\xD9", $stripped);
        self::assertSame(substr($jpeg, -100), substr($stripped, -100));
        self::assertInstanceOf(GdImage::class, imagecreatefromstring($stripped));
        self::assertSame([20, 10], \array_slice((array) getimagesizefromstring($stripped), 0, 2));
        self::assertSame($stripped, PublicOriginal::strip($stripped, 'image/jpeg'));
    }

    public function testAJfifHeaderTooShortForItsThumbnailFieldsIsDropped(): void
    {
        $jpeg = Images::jpeg(4, 4);
        $stripped = JpegXmp::strip("\xFF\xD8".Metadata::jpegSegment(0xE0, "JFIF\0\x01\x02\x01\0\x48\0\x48\x01").substr($jpeg, 20));

        self::assertIsString($stripped);
        self::assertNotContains(0xE0, Metadata::jpegSegments($stripped));
        self::assertSame(JpegXmp::strip("\xFF\xD8".substr($jpeg, 20)), $stripped);
    }

    public function testTheSmallestJfifHeaderIsKept(): void
    {
        $jpeg = Images::jpeg(4, 4);
        $stripped = JpegXmp::strip("\xFF\xD8".Metadata::jpegSegment(0xE0, "JFIF\0\x01\x02\x01\0\x48\0\x48\0\0").substr($jpeg, 20));

        self::assertSame([0xE0], \array_slice(Metadata::jpegSegments((string) $stripped), 0, 1));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableJpegs(): iterable
    {
        $jpeg = Images::jpeg(4, 4);

        yield 'not a JPEG image' => ["\x89PNG"];
        yield 'nothing after the start' => ["\xFF\xD8"];
        yield 'a marker byte alone' => ["\xFF\xD8\xFF"];
        yield 'an end without a start' => ["\x00\x00\xFF\xD9"];
        yield 'a scan header past the end' => ["\xFF\xD8\xFF\xDA\x00\x40"];
        yield 'a scan header of size zero' => ["\xFF\xD8\xFF\xDA\x00\x00\xFF\xD9"];
        yield 'a segment past the end' => ["\xFF\xD8\xFF\xE1\x00\x40Exif"];
        yield 'a segment of size one' => ["\xFF\xD8\xFF\xE1\x00\x01".substr($jpeg, 2)];
        yield 'a byte where a marker starts' => ["\xFF\xD8\x00\xE1".substr($jpeg, 2)];
        yield 'a scan that never ends' => [substr($jpeg, 0, -2)];
        yield 'a scan that ends on a marker byte' => ["\xFF\xD8\xFF\xDA\x00\x02ab\xFF"];
        yield 'a scan that ends on a stuffed byte' => ["\xFF\xD8\xFF\xDA\x00\x02ab\xFF\x00"];
        yield 'a segment after the scan past the end' => ["\xFF\xD8\xFF\xDA\x00\x02ab\xFF\xE1\x00\x40Exif"];
    }

    #[DataProvider('unreadableJpegs')]
    public function testAJpegTheReaderCannotFollowIsNotServed(string $jpeg): void
    {
        self::assertNull(PublicOriginal::strip($jpeg, 'image/jpeg'));
    }

    public function testAJpegThatEndsBeforeItsScanEndsThere(): void
    {
        self::assertSame("\xFF\xD8\xFF\xD9", JpegXmp::strip("\xFF\xD8".Metadata::jpegSegment(0xFE, 'x')."\xFF\xD9rest"));
        self::assertSame("\xFF\xD8\xFF\xDA\x00\x02\xFF\xD9", JpegXmp::strip("\xFF\xD8\xFF\xDA\x00\x02\xFF\xD9rest"));
        self::assertSame("\xFF\xD8\xFF\xD9", JpegXmp::strip("\xFF\xD8\xFF\xD9"));
    }

    public function testASegmentAfterTheTablesIsDroppedToo(): void
    {
        $jpeg = Images::jpeg(4, 4);
        $quantisation = strpos($jpeg, "\xFF\xDB");
        self::assertIsInt($quantisation);
        $tables = $quantisation + 2 + (\ord($jpeg[$quantisation + 2]) << 8 | \ord($jpeg[$quantisation + 3]));
        $tagged = substr($jpeg, 0, $tables).Metadata::jpegSegment(0xFE, 'COMMENT-SECRET').substr($jpeg, $tables);

        self::assertIsString(JpegXmp::strip($jpeg));
        self::assertSame(JpegXmp::strip($jpeg), JpegXmp::strip($tagged));
    }

    public function testTheSegmentsAfterTheFirstScanAreStrippedToo(): void
    {
        $jpeg = Images::jpeg(4, 4);
        $tagged = substr($jpeg, 0, -2)
            .Metadata::jpegSegment(0xE1, "Exif\0\0MM\0*GPS-SECRET")
            .Metadata::jpegSegment(0xED, 'Photoshop 3.0 IPTC-SECRET')
            .Metadata::jpegSegment(0xFE, 'COMMENT-SECRET')
            ."\xFF\xD9";

        $stripped = PublicOriginal::strip($tagged, 'image/jpeg');

        self::assertIsString($stripped);
        self::assertSame(JpegXmp::strip($jpeg), $stripped);
        self::assertStringNotContainsString('SECRET', $stripped);
    }

    public function testTheEntropyCodedBytesOfEachScanAreKeptAsTheyAre(): void
    {
        // Stuffed bytes, a restart marker and fill bytes inside or after the scans, two scans apart by a comment.
        $scans = "\xFF\xD8\xFF\xDA\x00\x02ab\xFF\x00cd\xFF\xD3ef\xFF\xD0\xFF\xD7"
            .Metadata::jpegSegment(0xFE, 'BETWEEN-SECRET')
            .Metadata::jpegSegment(0xC4, 'table')
            ."\xFF\xDA\x00\x02gh\xFF\xFF\xFF\xD9after";

        self::assertSame("\xFF\xD8\xFF\xDA\x00\x02ab\xFF\x00cd\xFF\xD3ef\xFF\xD0\xFF\xD7".Metadata::jpegSegment(0xC4, 'table')."\xFF\xDA\x00\x02gh\xFF\xD9", JpegXmp::strip($scans));
    }

    public function testAPngKeepsWhatDrawsItAndNothingElse(): void
    {
        $png = Images::png(8, 4);
        $tagged = substr($png, 0, 33)
            .Metadata::pngChunk('tEXt', "Comment\0TEXT-SECRET")
            .Metadata::pngChunk('iTXt', "XML:com.adobe.xmp\0\0\0\0\0<x:xmpmeta>XMP-SECRET</x:xmpmeta>")
            .Metadata::pngChunk('zTXt', "Author\0\0x")
            .Metadata::pngChunk('tIME', "\x07\xEA\x0B\x15\0\0\0")
            .Metadata::pngChunk('eXIf', 'MM-GPS-SECRET')
            .Metadata::pngChunk('caBX', 'C2PA-SECRET')
            .Metadata::pngChunk('gAMA', "\0\0\xB1\x8F")
            .Metadata::pngChunk('sRGB', "\0")
            .Metadata::pngChunk('pHYs', "\0\0\x0B\x13\0\0\x0B\x13\x01")
            .Metadata::pngChunk('tRNS', "\0\0")
            .Metadata::pngChunk('VITA', 'critical')
            .substr($png, 33)
            .'TRAILER';

        $stripped = PublicOriginal::strip($tagged, 'image/png');

        self::assertIsString($stripped);
        self::assertSame(['IHDR', 'gAMA', 'sRGB', 'pHYs', 'tRNS', 'VITA', ...\array_slice(Metadata::pngChunks($png), 1)], Metadata::pngChunks($stripped));
        foreach (['SECRET', 'TRAILER', 'tIME', 'zTXt'] as $gone) {
            self::assertStringNotContainsString($gone, $stripped);
        }

        self::assertSame(Metadata::pngChunk('IEND', ''), substr($stripped, -12));
    }

    public function testEveryChunkThatDrawsAPngIsKept(): void
    {
        $png = Images::png(8, 4);
        $drawn = ['tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'cICP', 'mDCv', 'cLLi', 'sBIT', 'bKGD', 'hIST', 'pHYs', 'sPLT', 'acTL', 'fcTL', 'fdAT'];
        $tagged = substr($png, 0, 33).implode('', array_map(static fn (string $type): string => Metadata::pngChunk($type, 'x'), $drawn)).substr($png, 33);

        self::assertSame($tagged, PngXmp::strip($tagged));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadablePngs(): iterable
    {
        $png = Images::png(8, 4);

        yield 'not a PNG image' => ["\xFF\xD8\xFF"];
        yield 'a chunk past the end' => [substr($png, 0, 40)];
        yield 'no end' => [substr($png, 0, -12)];
        yield 'a few bytes after the last chunk' => [substr($png, 0, -12).'abc'];
        yield 'an end cut short' => [substr($png, 0, -2)];
        yield 'another signature on a readable structure' => ["\x89PNG\r\n\x1A\x0B".substr($png, 8)];
    }

    #[DataProvider('unreadablePngs')]
    public function testAPngTheReaderCannotFollowIsNotServed(string $png): void
    {
        self::assertNull(PublicOriginal::strip($png, 'image/png'));
    }

    public function testAnExtendedWebpLosesItsExifItsXmpAndItsUnknownChunks(): void
    {
        $webp = $this->extendedWebp([
            ['ICCP', 'profile'],
            ['ALPH', 'alpha'],
            ['VP8 ', 'lossy'],
            ['EXIF', 'GPS-SECRET'],
            ['XMP ', 'XMP-SECRET'],
            ['C2PA', 'odd'],
        ], 0x2C);

        $stripped = PublicOriginal::strip($webp, 'image/webp');

        self::assertIsString($stripped);
        self::assertSame(['VP8X', 'ICCP', 'ALPH', 'VP8 '], Metadata::webpChunks($stripped));
        self::assertSame(\chr(0x20), $stripped[20]);
        self::assertStringNotContainsString('SECRET', $stripped);
        self::assertStringNotContainsString('odd', $stripped);
        self::assertSame(\strlen($stripped) - 8, Bytes::littleEndian($stripped, 4, 4));
        self::assertSame(substr($webp, 21, 9), substr($stripped, 21, 9));
    }

    public function testAnAnimatedWebpKeepsItsFrames(): void
    {
        $webp = $this->extendedWebp([['ANIM', 'loop'], ['ANMF', 'frame one'], ['ANMF', 'frame two']], 0x02);

        self::assertSame($webp, WebpXmp::strip($webp));
    }

    public function testASimpleWebpHasNoMetadataAndLosesWhatFollowsIt(): void
    {
        $webp = Images::webp(8, 4);

        self::assertSame($webp, PublicOriginal::strip($webp, 'image/webp'));
        self::assertSame($webp, PublicOriginal::strip($webp.'TRAILER', 'image/webp'));
        self::assertInstanceOf(GdImage::class, imagecreatefromstring((string) WebpXmp::strip($webp)));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableWebps(): iterable
    {
        yield 'not a WebP image' => ['GIF89a'];
        yield 'no chunk' => ['RIFF'.pack('V', 4).'WEBP'];
        yield 'a chunk past the end' => ['RIFF'.pack('V', 20).'WEBPVP8 '.pack('V', 40).'abcd'];
        yield 'a short header' => ['RIFF'.pack('V', 4 + 8 + 4).'WEBP'.Metadata::webpChunk('VP8X', 'abcd')];
    }

    #[DataProvider('unreadableWebps')]
    public function testAWebpTheReaderCannotFollowIsNotServed(string $webp): void
    {
        self::assertNull(PublicOriginal::strip($webp, 'image/webp'));
    }

    public function testTheMetadataItemsOfAnAvifAreOverwrittenInPlace(): void
    {
        $avif = Heif::build([
            'items' => [
                ['id' => 1, 'extents' => [['data' => 'primary image', 'where' => 'after']]],
                ['id' => 2, 'type' => 'Exif', 'extents' => [['data' => 'GPS-SECRET', 'where' => 'after'], ['data' => 'MORE-GPS', 'where' => 'before']]],
                ['id' => 3, 'type' => 'mime', 'extents' => [['data' => 'XMP-SECRET', 'where' => 'before']]],
                ['id' => 4, 'type' => 'Exif', 'method' => 1, 'extents' => [['offset' => 2, 'length' => 6]]],
                ['id' => 5, 'type' => 'hvc1', 'extents' => [['data' => 'another picture', 'where' => 'after']]],
            ],
            'raw' => ['idat' => 'abIDAT-Xcd'],
            'order' => ['hdlr', 'pitm', 'iinf', 'iloc', 'idat'],
            'iloc' => 1,
        ]);

        $stripped = PublicOriginal::strip($avif, 'image/avif');

        self::assertIsString($stripped);
        self::assertSame(\strlen($avif), \strlen($stripped));
        foreach (['GPS-SECRET', 'MORE-GPS', 'XMP-SECRET', 'IDAT-X'] as $gone) {
            self::assertStringNotContainsString($gone, $stripped);
        }

        self::assertStringContainsString('ab'.str_repeat("\0", 6).'cd', $stripped);
        self::assertStringContainsString('primary image', $stripped);
        self::assertStringContainsString('another picture', $stripped);
        self::assertSame(Heif::read($avif)['types'], Heif::read($stripped)['types']);
    }

    public function testAnAvifItemCountedFromABaseOffsetAndEndingTheFileIsOverwritten(): void
    {
        $avif = Heif::build(['base' => 4, 'items' => [['id' => 1, 'extents' => [['data' => 'primary image', 'where' => 'after']]], ['id' => 2, 'type' => 'Exif', 'extents' => [['data' => 'GPS-SECRET', 'where' => 'after']]]]]);

        self::assertStringEndsWith('GPS-SECRET', $avif);
        self::assertSame(substr($avif, 0, -10).str_repeat("\0", 10), AvifXmp::strip($avif));
    }

    public function testAnAvifWithAVersionOneEntryHasNoTypeToRead(): void
    {
        $avif = Heif::build(['infe' => 1, 'items' => [['id' => 1, 'type' => 'Exif', 'extents' => [['data' => 'kept', 'where' => 'after']]]]]);

        self::assertSame($avif, AvifXmp::strip($avif));
    }

    public function testAnAvifWithAVersionThreeEntryIsRead(): void
    {
        $avif = Heif::build(['infe' => 3, 'items' => [['id' => 1, 'extents' => [['data' => 'primary', 'where' => 'after']]], ['id' => 70000, 'type' => 'Exif', 'extents' => [['data' => 'GPS-SECRET', 'where' => 'after']]]], 'iloc' => 2]);

        $stripped = AvifXmp::strip($avif);

        self::assertIsString($stripped);
        self::assertStringNotContainsString('GPS-SECRET', $stripped);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableAvifs(): iterable
    {
        yield 'not an AVIF image' => ['GIF89a'];
        yield 'an item without length' => [Heif::build(['items' => [['id' => 1, 'type' => 'Exif', 'extents' => [['offset' => 0, 'length' => 0]]]]])];
        yield 'an item past the end' => [Heif::build(['items' => [['id' => 1, 'type' => 'Exif', 'extents' => [['offset' => 4000, 'length' => 4]]]]])];
        yield 'an item in a missing idat' => [Heif::build(['items' => [['id' => 1, 'type' => 'mime', 'method' => 1, 'extents' => [['offset' => 0, 'length' => 1]]]], 'iloc' => 1])];
        yield 'an item past its idat' => [Heif::build(['items' => [['id' => 1, 'type' => 'mime', 'method' => 1, 'extents' => [['offset' => 2, 'length' => 3]]]], 'iloc' => 1, 'raw' => ['idat' => 'abcd'], 'order' => ['hdlr', 'pitm', 'iinf', 'iloc', 'idat']])];
        yield 'an item in another file' => [Heif::build(['items' => [['id' => 1, 'type' => 'Exif', 'method' => 2, 'extents' => [['offset' => 0, 'length' => 1]]]], 'iloc' => 1])];
        yield 'a broken entry box' => [Heif::build(['raw' => ['iinf' => "\0\0\0\0\0\x01junk"]])];
        yield 'a broken location box' => [Heif::build(['raw' => ['iloc' => "\x03\0\0\0\x44\0\0\0"]])];
    }

    #[DataProvider('unreadableAvifs')]
    public function testAnAvifTheReaderCannotFollowIsNotServed(string $avif): void
    {
        self::assertNull(PublicOriginal::strip($avif, 'image/avif'));
    }

    public function testAGifLosesItsCommentsAndXmpButKeepsItsLoop(): void
    {
        $gif = Images::gif(8, 4);
        $headerLength = 13 + 3 * (2 << (\ord($gif[10]) & 0x07));
        $tagged = substr($gif, 0, $headerLength)
            ."\x21\xFF\x0BNETSCAPE2.0\x03\x01\0\0\0"
            ."\x21\xFE\x0ECOMMENT-SECRET\0"
            ."\x21\xFF\x0BXMP DataXMP\x0AXMP-SECRET\0"
            ."\x21\x01\x0Cplain text..\0"
            .substr($gif, $headerLength, -1)
            ."\x3BTRAILER";

        $stripped = PublicOriginal::strip($tagged, 'image/gif');

        self::assertIsString($stripped);
        self::assertStringContainsString('NETSCAPE2.0', $stripped);
        self::assertStringContainsString('plain text', $stripped);
        foreach (['SECRET', 'XMP', 'TRAILER'] as $gone) {
            self::assertStringNotContainsString($gone, $stripped);
        }

        self::assertSame(substr($gif, 0, $headerLength)."\x21\xFF\x0BNETSCAPE2.0\x03\x01\0\0\0\x21\x01\x0Cplain text..\0".substr($gif, $headerLength), $stripped);
        self::assertInstanceOf(GdImage::class, imagecreatefromstring($stripped));
        self::assertSame("GIF87a\0\0\0\0\0\0\0\x3B", GifMetadata::strip("GIF87a\0\0\0\0\0\0\0\x3B"));
        self::assertSame(
            "GIF89a\0\0\0\0\0\0\0\x21\xFF\x0BANIMEXTS1.0\x03\x01\0\0\0\x3B",
            GifMetadata::strip("GIF89a\0\0\0\0\0\0\0\x21\xFF\x0BANIMEXTS1.0\x03\x01\0\0\0\x3B"),
        );
    }

    public function testTheLocalColourTableOfAGifFrameIsSkipped(): void
    {
        // One frame of 1 × 1 with a local table of two colours, whose bytes would read as a trailer.
        $frame = "\x2C\0\0\0\0\x01\0\x01\0\x80".';;;;;;'."\x02\x02\x44\x01\0";
        $gif = "GIF89a\x01\0\x01\0\0\0\0".$frame."\x3B";

        self::assertSame($gif, GifMetadata::strip($gif));
    }

    public function testTheGlobalColourTableOfAGifIsMeasuredFromItsFlags(): void
    {
        // Bytes of a table that would read as a trailer, after a header that announces none, two colours or 256.
        self::assertSame("GIF89a\0\0\0\0\x01\0\0\x3B", GifMetadata::strip("GIF89a\0\0\0\0\x01\0\0\x3B\x3B"));

        foreach (["\x80" => 6, "\x81" => 12, "\x8F" => 768] as $flags => $table) {
            $gif = "GIF89a\0\0\0\0".$flags."\0\0".str_repeat(';', $table)."\x3B";
            self::assertSame($gif, GifMetadata::strip($gif.'after'));
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableGifs(): iterable
    {
        yield 'not a GIF image' => ['GIF88a'];
        yield 'another signature on a readable structure' => ["GIF88a\0\0\0\0\0\0\0\x3B"];
        yield 'a header alone' => ["GIF89a\0\0\0\0\0\0\0"];
        yield 'an unknown block' => ["GIF89a\0\0\0\0\0\0\0\x00\x3B"];
        yield 'an extension past the end' => ["GIF89a\0\0\0\0\0\0\0\x21\xFE\x10abc"];
        yield 'a comment without its terminator' => ["GIF89a\0\0\0\0\0\0\0\x21\xFE\x03abc"];
        yield 'an image past the end' => ["GIF89a\0\0\0\0\0\0\0\x2C\0\0\0\0\x01\0\x01\0\0\x02\x05ab"];
        yield 'a header that announces a table it lacks' => ["GIF89a\0\0\0\0\x87\0\0\x3B"];
    }

    #[DataProvider('unreadableGifs')]
    public function testAGifTheReaderCannotFollowIsNotServed(string $gif): void
    {
        self::assertNull(PublicOriginal::strip($gif, 'image/gif'));
    }

    public function testAnotherTypeIsServedAsItIs(): void
    {
        self::assertSame('%PDF-1.7 Exif', PublicOriginal::strip('%PDF-1.7 Exif', 'application/pdf'));
        self::assertSame('<svg/>', PublicOriginal::strip('<svg/>', 'image/svg+xml'));
        self::assertSame(['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif'], PublicOriginal::TYPES);
    }

    /**
     * @param list<array{string, string}> $chunks
     */
    private function extendedWebp(array $chunks, int $flags): string
    {
        $body = Metadata::webpChunk('VP8X', \chr($flags & 0xFF)."\0\0\0\x07\0\0\x03\0\0");

        foreach ($chunks as [$type, $data]) {
            $body .= Metadata::webpChunk($type, $data);
        }

        return 'RIFF'.pack('V', 4 + \strlen($body)).'WEBP'.$body;
    }
}
