<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Xmp;

use Phil\MediaBundle\Domain\Media\Orientation;

/**
 * The orientation an image file declares: the EXIF of a JPEG, PNG, WebP or TIFF image, and the `irot` and `imir`
 * properties of an AVIF or HEIC image, whose EXIF orientation is not applied (ISO/IEC 23008-12, 6.5.10 and 6.5.12).
 * A file that declares none, or one the reader cannot follow, is upright.
 *
 * @internal
 */
final class ImageOrientation
{
    private const int TAG = 0x0112;

    private const int SHORT = 3;

    public static function read(string $image): Orientation
    {
        $exif = match (true) {
            str_starts_with($image, "\xFF\xD8") => JpegXmp::exif($image),
            str_starts_with($image, "\x89PNG") => PngXmp::exif($image),
            str_starts_with($image, 'RIFF') => WebpXmp::exif($image),
            str_starts_with($image, "II*\0"), str_starts_with($image, "MM\0*") => $image,
            'ftyp' === substr($image, 4, 4) => null,
            default => '',
        };

        return null === $exif ? AvifXmp::orientation($image) : self::ofExif($exif);
    }

    /**
     * A JPEG, PNG or WebP image without EXIF, given one that holds its orientation and nothing else. Any other image is
     * returned as it is: an AVIF image keeps its orientation outside its metadata.
     */
    public static function write(string $image, string $mimeType, Orientation $orientation): string
    {
        if (Orientation::Upright === $orientation) {
            return $image;
        }

        // Big-endian, one directory of one entry, no next directory.
        $exif = "MM\0*".pack('NnnnNnnN', 8, 1, self::TAG, self::SHORT, 1, $orientation->value, 0, 0);

        return match ($mimeType) {
            'image/jpeg' => JpegXmp::withExif($image, $exif),
            'image/png' => PngXmp::withExif($image, $exif),
            'image/webp' => WebpXmp::withExif($image, $exif),
            default => $image,
        };
    }

    /**
     * The tag of the first directory, a single `SHORT` (TIFF 6.0, section 2).
     */
    private static function ofExif(string $exif): Orientation
    {
        $read = match (substr($exif, 0, 4)) {
            "II*\0" => Bytes::littleEndian(...),
            "MM\0*" => Bytes::bigEndian(...),
            default => null,
        };

        if (null === $read) {
            return Orientation::Upright;
        }

        $directory = $read($exif, 4, 4);
        $entries = $read($exif, $directory, 2);

        for ($index = 0; $index < $entries; ++$index) {
            $entry = $directory + 2 + 12 * $index;

            if (self::TAG === $read($exif, $entry, 2)) {
                $single = self::SHORT === $read($exif, $entry + 2, 2) && 1 === $read($exif, $entry + 4, 4);

                return ($single ? Orientation::tryFrom($read($exif, $entry + 8, 2)) : null) ?? Orientation::Upright;
            }
        }

        return Orientation::Upright;
    }
}
