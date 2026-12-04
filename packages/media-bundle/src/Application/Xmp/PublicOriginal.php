<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Xmp;

/**
 * An original image as the public is served it: its metadata stripped without decoding it again — EXIF with its GPS
 * position and its thumbnail, XMP, IPTC, comments —, so that the file a visitor downloads does not say where, when or
 * with what it was taken. JPEG, PNG, WebP, AVIF and GIF are read; another type is returned as it is.
 *
 * @internal
 */
final class PublicOriginal
{
    /** The media types whose metadata is stripped. */
    public const array TYPES = ['image/jpeg', 'image/png', 'image/webp', 'image/avif', 'image/gif'];

    /**
     * The file stripped of its metadata; the file as it is for a type outside `TYPES`; `null` when the image is not one
     * the reader follows, which must not then be served as it is.
     */
    public static function strip(string $file, string $mimeType): ?string
    {
        return match ($mimeType) {
            'image/jpeg' => JpegXmp::strip($file),
            'image/png' => PngXmp::strip($file),
            'image/webp' => WebpXmp::strip($file),
            'image/avif' => AvifXmp::strip($file),
            'image/gif' => GifMetadata::strip($file),
            default => $file,
        };
    }
}
