<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Xmp;

/**
 * An XMP packet in a JPEG image: an `APP1` segment after the `JFIF` header, the `APP1` segments already there — EXIF
 * and XMP —, the `APP13` segment of IPTC and the comments dropped. The other segments, the ICC profile of `APP2`
 * among them, are kept as they are.
 *
 * @internal
 */
final class JpegXmp
{
    /** What opens the `APP1` segment of an XMP packet. */
    private const string HEADER = "http://ns.adobe.com/xap/1.0/\0";

    /** The segments dropped: `APP1` (EXIF, XMP), `APP13` (IPTC) and `COM`. */
    private const array DROPPED = [0xE1, 0xED, 0xFE];

    /**
     * The image with the packet, or `null` when it is not a JPEG image the writer reads or the packet does not fit in a
     * segment.
     */
    public static function write(string $image, string $packet): ?string
    {
        $segment = self::HEADER.$packet;

        if (!str_starts_with($image, "\xFF\xD8") || \strlen($segment) > 0xFFFD) {
            return null;
        }

        $head = '';
        $kept = '';
        $offset = 2;
        $length = \strlen($image);

        while ($offset + 2 <= $length && "\xFF" === $image[$offset]) {
            $marker = \ord($image[$offset + 1]);

            if (0xDA === $marker || 0xD9 === $marker) {
                // The scan, or the end: the rest is the image itself.
                return "\xFF\xD8".$head."\xFF\xE1".pack('n', \strlen($segment) + 2).$segment.$kept.substr($image, $offset);
            }

            // A size below 2, or one that runs past the file, leaves the offset where no marker starts or past the end:
            // the loop stops and the image is refused.
            $size = Bytes::bigEndian($image, $offset + 2, 2);
            $end = $offset + 2 + $size;
            $bytes = substr($image, $offset, $end - $offset);

            if (0xE0 === $marker && '' === $kept) {
                $head .= $bytes;
            } elseif (!\in_array($marker, self::DROPPED, true)) {
                $kept .= $bytes;
            }

            $offset = $end;
        }

        return null;
    }

    /**
     * The image with every segment that may describe the picture or the person who took it dropped — EXIF and its
     * thumbnail (IFD1), XMP, IPTC, the FlashPix and multi-picture extensions, comments, any other application segment —
     * and everything after the end of the image cut off, the secondary images of a multi-picture file among it. The
     * `JFIF` header loses its thumbnail; the ICC profile (`APP2`) and the `Adobe` segment (`APP14`), which decide the
     * colours, are kept. `null` when it is not a JPEG image the reader follows to its end.
     */
    public static function strip(string $image): ?string
    {
        if (!str_starts_with($image, "\xFF\xD8")) {
            return null;
        }

        $kept = "\xFF\xD8";
        $offset = 2;
        $length = \strlen($image);

        while ($offset + 2 <= $length && "\xFF" === $image[$offset]) {
            $marker = \ord($image[$offset + 1]);

            if (0xD9 === $marker) {
                return $kept."\xFF\xD9";
            }

            $size = Bytes::bigEndian($image, $offset + 2, 2);
            $end = $offset + 2 + $size;

            if ($size < 2 || $end > $length) {
                return null;
            }

            $kept .= self::kept($marker, substr($image, $offset, $end - $offset));

            if (0xDA === $marker) {
                // The scan: entropy-coded bytes never hold 0xFF 0xD9, so the first one after it ends the image; the
                // markers between the scans of a progressive image are tables, kept with the bytes.
                $stop = strpos($image, "\xFF\xD9", $end);

                return false === $stop ? null : $kept.substr($image, $end, $stop + 2 - $end);
            }

            $offset = $end;
        }

        return null;
    }

    /**
     * A segment as the stripped image keeps it: whole, without its thumbnail, or not at all.
     */
    private static function kept(int $marker, string $segment): string
    {
        $data = substr($segment, 4);

        return match (true) {
            0xE0 === $marker => str_starts_with($data, "JFIF\0") && \strlen($data) >= 14 ? "\xFF\xE0\x00\x10".substr($data, 0, 12)."\0\0" : '',
            0xE2 === $marker => str_starts_with($data, "ICC_PROFILE\0") ? $segment : '',
            0xEE === $marker => str_starts_with($data, 'Adobe') ? $segment : '',
            $marker >= 0xE1 && $marker <= 0xEF, 0xFE === $marker => '',
            default => $segment,
        };
    }
}
