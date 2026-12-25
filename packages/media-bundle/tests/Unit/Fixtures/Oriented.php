<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use Phil\MediaBundle\Domain\Media\Orientation;

/**
 * One picture of 96 × 48 pixels — red, green, blue and white quarters — kept in the eight orientations, as a phone keeps
 * its photos: JPEG images turned without loss by `jpegtran`, with the orientation in their EXIF; AVIF images of
 * `avifenc`, with `irot` and `imir`; a HEIC image of macOS. ImageMagick shows them all alike.
 */
final class Oriented
{
    public const array QUARTERS = ['red', 'green', 'blue', 'white'];

    public static function jpeg(Orientation $orientation): string
    {
        return self::file($orientation->value.'.jpg');
    }

    public static function avif(Orientation $orientation): string
    {
        return self::file($orientation->value.'.avif');
    }

    public static function heic(): string
    {
        return self::file('6.heic');
    }

    /**
     * A PNG image whose picture, once upright, is 7 × 5 pixels each of its own colour, the first translucent.
     */
    public static function png(Orientation $orientation, bool $declared = true): string
    {
        [$width, $height] = $orientation->value >= 5 ? [5, 7] : [7, 5];
        $image = Images::canvas($width, $height);
        imagealphablending($image, false);
        imagesavealpha($image, true);

        for ($y = 0; $y < 5; ++$y) {
            for ($x = 0; $x < 7; ++$x) {
                // Where the first row and the first column of the file are shown (CIPA DC-008, table of `Orientation`).
                [$column, $row] = match ($orientation->value) {
                    1 => [$x, $y],
                    2 => [6 - $x, $y],
                    3 => [6 - $x, 4 - $y],
                    4 => [$x, 4 - $y],
                    5 => [$y, $x],
                    6 => [$y, 6 - $x],
                    7 => [4 - $y, 6 - $x],
                    8 => [4 - $y, $x],
                };
                imagesetpixel($image, $column, $row, (0 === $x + $y ? 0x40000000 : 0) | ($x * 30 << 16) | ($y * 50 << 8) | 0x55);
            }
        }

        ob_start();
        imagepng($image);
        $png = (string) ob_get_clean();

        return $declared ? self::withChunk($png, self::exif($orientation->value)) : $png;
    }

    /**
     * A lossy WebP image of 96 × 48 pixels made extended, its EXIF last, with or without the `Exif` header.
     */
    public static function webp(string $exif): string
    {
        $simple = Images::webp(96, 48);
        $body = 'VP8X'.pack('V', 10)."\x08\0\0\0\x5F\0\0\x2F\0\0".substr($simple, 12).'EXIF'.pack('V', \strlen($exif)).$exif.(1 === \strlen($exif) % 2 ? "\0" : '');

        return 'RIFF'.pack('V', 4 + \strlen($body)).'WEBP'.$body;
    }

    /**
     * An EXIF of two entries, the orientation second.
     */
    public static function exif(int $value, bool $bigEndian = false, int $type = 3, int $count = 1): string
    {
        return $bigEndian
            ? "MM\0*".pack('NnnnNNnnNnnN', 8, 2, 0x10F, 2, 4, 0x68696C00, 0x112, $type, $count, $value, 0, 0)
            : "II*\0".pack('VvvvVVvvVvvV', 8, 2, 0x10F, 2, 4, 0x6C6968, 0x112, $type, $count, $value, 0, 0);
    }

    /**
     * The colours in the middle of the four quarters of an image, and its size.
     *
     * @return array{int, int, list<string>}
     */
    public static function seen(string $image): array
    {
        $size = getimagesizefromstring($image);
        \assert(false !== $size);
        $colors = [];

        foreach ([[1, 1], [3, 1], [1, 3], [3, 3]] as [$x, $y]) {
            [$red, $green] = Images::color($image, intdiv($size[0] * $x, 4), intdiv($size[1] * $y, 4));
            $colors[] = match (true) {
                $red > 150 && $green > 150 => 'white',
                $red > 150 => 'red',
                $green > 150 => 'green',
                default => 'blue',
            };
        }

        return [$size[0], $size[1], $colors];
    }

    public static function withChunk(string $png, string $exif): string
    {
        return substr($png, 0, 33).pack('N', \strlen($exif)).'eXIf'.$exif.pack('N', crc32('eXIf'.$exif)).substr($png, 33);
    }

    private static function file(string $name): string
    {
        return (string) file_get_contents(__DIR__.'/orientation/'.$name);
    }
}
