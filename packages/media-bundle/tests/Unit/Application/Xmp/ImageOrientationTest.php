<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Application\Xmp;

use Phil\MediaBundle\Application\Xmp\AvifXmp;
use Phil\MediaBundle\Application\Xmp\ImageOrientation;
use Phil\MediaBundle\Application\Xmp\JpegXmp;
use Phil\MediaBundle\Application\Xmp\PngXmp;
use Phil\MediaBundle\Application\Xmp\PublicOriginal;
use Phil\MediaBundle\Application\Xmp\WebpXmp;
use Phil\MediaBundle\Domain\Media\Orientation;
use Phil\MediaBundle\Tests\Unit\Fixtures\Images;
use Phil\MediaBundle\Tests\Unit\Fixtures\Oriented;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(ImageOrientation::class)]
#[CoversClass(JpegXmp::class)]
#[CoversClass(PngXmp::class)]
#[CoversClass(WebpXmp::class)]
#[CoversClass(AvifXmp::class)]
final class ImageOrientationTest extends TestCase
{
    public function testTheOrientationIsReadInEveryFileType(): void
    {
        foreach (Orientation::cases() as $orientation) {
            $exif = Oriented::exif($orientation->value);

            self::assertSame($orientation, ImageOrientation::read(Oriented::jpeg($orientation)));
            self::assertSame($orientation, ImageOrientation::read(Oriented::avif($orientation)));
            self::assertSame($orientation, ImageOrientation::read(Oriented::png($orientation)));
            self::assertSame($orientation, ImageOrientation::read(Oriented::webp($exif)));
            self::assertSame($orientation, ImageOrientation::read(Oriented::webp("Exif\0\0".$exif)));
            self::assertSame($orientation, ImageOrientation::read($exif), 'a TIFF image is the structure itself');
            self::assertSame($orientation, ImageOrientation::read(Oriented::exif($orientation->value, true)));
        }

        self::assertSame(Orientation::Clockwise, ImageOrientation::read(Oriented::heic()));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function upright(): iterable
    {
        yield 'JPEG without EXIF' => [Images::jpeg(4, 4)];
        yield 'PNG without EXIF' => [Images::png(4, 4)];
        yield 'simple WebP' => [Images::webp(4, 4)];
        yield 'AVIF without a rotation' => [Images::avif(16, 16)];
        yield 'GIF' => [Images::gif(4, 4)];
        yield 'empty' => [''];
        yield 'text' => ['orientation'];
        yield 'value 0' => [Oriented::exif(0)];
        yield 'value 9' => [Oriented::exif(9)];
        yield 'a LONG' => [Oriented::exif(6, type: 4)];
        yield 'two values' => [Oriented::exif(6, count: 2)];
        yield 'EXIF of an unknown byte order' => [Oriented::webp('XX'.substr(Oriented::exif(6), 2))];
        yield 'a directory past the end' => ["II*\0".pack('V', 5000)];
        yield 'an entry past the count' => [str_replace("\x08\0\0\0\2\0", "\x08\0\0\0\1\0", Oriented::exif(6))];
        yield 'an entry before the directory' => ["MM\0*".pack('NnnNnn', 18, 0x112, 3, 1, 6, 0)];
        yield 'entries cut off' => [substr(Oriented::exif(6), 0, 22)];
        yield 'JPEG cut in its first marker' => ["\xFF\xD8\xFF"];
        yield 'JPEG with its EXIF after the scan' => ["\xFF\xD8\xFF\xDA\0\2".substr(Oriented::jpeg(Orientation::Clockwise), 20)];
        yield 'JPEG with its EXIF after its end' => ["\xFF\xD8\xFF\xD9".substr(Oriented::jpeg(Orientation::Clockwise), 20)];
        yield 'PNG with its EXIF after its end' => [Images::png(4, 4).substr(Oriented::withChunk(str_repeat(' ', 33), Oriented::exif(6)), 33)];
        yield 'AVIF cut off' => [substr(Oriented::avif(Orientation::Clockwise), 0, 200)];
    }

    #[DataProvider('upright')]
    public function testAnImageThatDeclaresNoneIsUpright(string $image): void
    {
        self::assertSame(Orientation::Upright, ImageOrientation::read($image));
    }

    public function testTheFillBytesOfAJpegImageAreSkipped(): void
    {
        $jpeg = Oriented::jpeg(Orientation::Clockwise);

        self::assertSame(Orientation::Clockwise, ImageOrientation::read(substr($jpeg, 0, 20)."\xFF\xFF".substr($jpeg, 20)));
    }

    public function testTheExifOfAJpegImageEndsWithItsSegment(): void
    {
        $whole = substr(Oriented::exif(6, true), 0, 32);
        self::assertStringEndsWith("\6", $whole);
        self::assertSame(Orientation::Clockwise, ImageOrientation::read("\xFF\xD8\xFF\xE1".pack('n', 8 + 32)."Exif\0\0".$whole));

        $cut = substr(Oriented::exif(6), 0, 30);
        self::assertSame(Orientation::Upright, ImageOrientation::read("\xFF\xD8\xFF\xE1".pack('n', 8 + 30)."Exif\0\0".$cut."\6\0"));
    }

    public function testTheXmpOfAJpegImageIsNotItsExif(): void
    {
        $jpeg = Oriented::jpeg(Orientation::Clockwise);
        $xmp = "http://ns.adobe.com/xap/1.0/\0<x/>";

        self::assertSame(Orientation::Clockwise, ImageOrientation::read("\xFF\xD8\xFF\xE1".pack('n', \strlen($xmp) + 2).$xmp.substr($jpeg, 2)));
    }

    public function testAStrippedImageIsGivenItsOrientationAndNothingElse(): void
    {
        foreach (['image/jpeg' => Oriented::jpeg(...), 'image/png' => Oriented::png(...), 'image/webp' => static fn (Orientation $orientation): string => Oriented::webp(Oriented::exif($orientation->value))] as $mimeType => $file) {
            foreach (Orientation::cases() as $orientation) {
                $image = $file($orientation);
                self::assertStringContainsString('hil', $image);
                $stripped = (string) PublicOriginal::strip($image, $mimeType);
                self::assertSame(Orientation::Upright, ImageOrientation::read($stripped));

                $written = ImageOrientation::write($stripped, $mimeType, $orientation);

                self::assertSame($orientation, ImageOrientation::read($written));
                self::assertStringNotContainsString('hil', $written);
                self::assertSame($stripped, PublicOriginal::strip($written, $mimeType));
                self::assertNotFalse(imagecreatefromstring($written));
                self::assertSame(Orientation::Upright === $orientation, $stripped === $written);
            }
        }
    }

    public function testTheExifOfAJpegImageFollowsItsJfifHeader(): void
    {
        $stripped = (string) PublicOriginal::strip(Oriented::jpeg(Orientation::HalfTurn), 'image/jpeg');
        $exif = "\xFF\xE1\0\x22Exif\0\0MM\0*\0\0\0\x08\0\x01\x01\x12\0\x03\0\0\0\x01\0\x03\0\0\0\0\0\0";

        self::assertSame(substr($stripped, 0, 20).$exif.substr($stripped, 20), ImageOrientation::write($stripped, 'image/jpeg', Orientation::HalfTurn));

        $bare = "\xFF\xD8".substr($stripped, 20);
        self::assertSame("\xFF\xD8".$exif.substr($bare, 2), ImageOrientation::write($bare, 'image/jpeg', Orientation::HalfTurn));
    }

    public function testTheExifOfAWebpImagePrecedesItsXmp(): void
    {
        $stripped = (string) PublicOriginal::strip(Oriented::webp(Oriented::exif(6)), 'image/webp');
        $packed = (string) WebpXmp::write($stripped, '<x:xmpmeta/>');
        $written = ImageOrientation::write($packed, 'image/webp', Orientation::Clockwise);

        self::assertSame(\strlen($written) - 8, unpack('V', substr($written, 4, 4))[1] ?? null);
        self::assertSame("\x0C", $written[20], 'the flags of EXIF and XMP');
        self::assertLessThan(strpos($written, 'XMP '), strpos($written, 'EXIF'));
        self::assertSame(Orientation::Clockwise, ImageOrientation::read($written));

        $followed = substr($packed, 0, 4).pack('V', \strlen($packed)).substr($packed, 8)."LAST\0\0\0\0";
        self::assertStringContainsString(substr($followed, (int) strpos($followed, 'XMP ')), ImageOrientation::write($followed, 'image/webp', Orientation::Clockwise));
    }

    public function testAnImageWithNoRoomForExifIsReturnedAsItIs(): void
    {
        self::assertSame('GIF', ImageOrientation::write('GIF', 'image/gif', Orientation::Clockwise));
        self::assertSame(Images::webp(4, 4), ImageOrientation::write(Images::webp(4, 4), 'image/webp', Orientation::Clockwise));
        self::assertSame('no', ImageOrientation::write('no', 'image/webp', Orientation::Clockwise));
    }

    public function testThePropertiesOfTheOtherItemsOfAnAvifImageAreNotRead(): void
    {
        $irot = $this->box('irot', "\x03");
        $free = $this->box('free', '');

        self::assertSame(Orientation::Clockwise, ImageOrientation::read($this->avif($free.$irot, "\0\0\0\0\0\0\0\2\0\5\2\1\1\0\1\1\x82")));
        self::assertSame(Orientation::Upright, ImageOrientation::read($this->avif($free.$irot, "\0\0\0\0\0\0\0\1\0\5\1\x82")));
        self::assertSame(Orientation::Upright, ImageOrientation::read($this->avif($free.$irot, "\0\0\0\0\0\0\0\1\0\1\0")));
        self::assertSame(Orientation::Upright, ImageOrientation::read($this->avif($free.$irot, "\0\0\0\0\0\0\0\1\0\1\1\x83")), 'no such property');
        self::assertSame(Orientation::Clockwise, ImageOrientation::read($this->avif($free.$irot, "\1\0\0\0\0\0\0\2\0\0\0\5\1\1\0\0\0\1\1\x82")), 'identifiers of 4 bytes');
        self::assertSame(Orientation::Clockwise, ImageOrientation::read($this->avif($free.$irot, "\0\0\0\1\0\0\0\2\0\5\2\0\1\0\1\0\1\1\x80\2")), 'indexes of 15 bits');
        self::assertSame(Orientation::Clockwise, ImageOrientation::read($this->avif(str_repeat($free, 299).$irot, "\0\0\0\1\0\0\0\1\0\1\1\x81\x2C")));
        self::assertSame(Orientation::Upright, ImageOrientation::read($this->avif($free.$irot, "\0\0\0\0\0\0\0\1\0\1")), 'cut before its count');
        self::assertSame(Orientation::Upright, ImageOrientation::read($this->avif($free.$irot, "\0\0\0\0\0\0\0\2\0\1\1\1\2\1\0")), 'the bytes of the next item');
        // A box whose size, in 64 bits, and type read as an association of item 1.
        self::assertSame(Orientation::Upright, ImageOrientation::read($this->avif($free.$irot, "\0\0\0\0\0\0\0\2\0\5\3\1", pack('N', 1)."\1\x82ab".pack('J', 16))), 'the bytes of the next box');
        self::assertSame(Orientation::Clockwise, ImageOrientation::read($this->avif($free.$irot, "\0\1\0\0\0\0\0\1\0\1\1\x82")), 'flags of no known meaning');
        self::assertSame(Orientation::Clockwise, ImageOrientation::read($this->avif(str_repeat($free, 126).$irot, "\0\0\0\0\0\0\0\1\0\1\1\xFF")), 'the last index of 7 bits');
        self::assertSame(Orientation::Clockwise, ImageOrientation::read($this->avif(str_repeat($free, 0x7FFE).$irot, "\0\0\0\1\0\0\0\1\0\1\2\0\1\xFF\xFF")), 'the last index of 15 bits');
    }

    public function testTheBitsReservedInTheRotationAndTheMirrorAreIgnored(): void
    {
        self::assertSame(Orientation::MirroredClockwise, ImageOrientation::read($this->avif($this->box('irot', "\xFF").$this->box('imir', "\xFE"), "\0\0\0\0\0\0\0\1\0\1\2\1\2")));
    }

    /**
     * A HEIF file whose primary item is item 1, with these properties and associations.
     */
    private function avif(string $properties, string $associations, string $between = ''): string
    {
        $meta = "\0\0\0\0"
            .$this->box('hdlr', "\0\0\0\0\0\0\0\0pict".str_repeat("\0", 13))
            .$this->box('pitm', "\0\0\0\0\0\1")
            .$this->box('iinf', "\0\0\0\0\0\0")
            .$this->box('iloc', "\0\0\0\0\x44\0\0\0")
            .$this->box('iprp', $this->box('ipma', $associations).$between.$this->box('ipco', $properties));

        return $this->box('ftyp', "avif\0\0\0\0avif").$this->box('meta', $meta);
    }

    private function box(string $type, string $payload): string
    {
        return pack('N', 8 + \strlen($payload)).$type.$payload;
    }
}
