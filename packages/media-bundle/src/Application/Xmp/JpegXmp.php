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

    private const string EXIF = "Exif\0\0";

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

            if (0xFF === $marker) {
                // A fill byte before a marker.
                ++$offset;

                continue;
            }

            if (0xD9 === $marker) {
                return $kept."\xFF\xD9";
            }

            $size = Bytes::bigEndian($image, $offset + 2, 2);
            $end = $offset + 2 + $size;

            if ($size < 2 || $end > $length) {
                return null;
            }

            $kept .= self::kept($marker, substr($image, $offset, $end - $offset));
            $offset = $end;

            if (0xDA === $marker) {
                // The segments between the scans of a progressive image are filtered as the ones before the first.
                $next = self::markerAfterScan($image, $offset);

                if (null === $next) {
                    return null;
                }

                $kept .= substr($image, $offset, $next - $offset);
                $offset = $next;
            }
        }

        return null;
    }

    /**
     * The TIFF structure of the first EXIF segment before the image data; empty without one.
     */
    public static function exif(string $image): string
    {
        $offset = 2;

        while ("\xFF" === ($image[$offset] ?? null)) {
            $marker = Bytes::bigEndian($image, $offset + 1, 1);

            if (0xFF === $marker) {
                // A fill byte before a marker.
                ++$offset;

                continue;
            }

            if (0xDA === $marker) {
                return '';
            }

            $size = Bytes::bigEndian($image, $offset + 2, 2);

            if (0xE1 === $marker && self::EXIF === substr($image, $offset + 4, 6)) {
                return substr($image, $offset + 10, $size - 8);
            }

            $offset += 2 + $size;
        }

        return '';
    }

    /**
     * An image without EXIF, given this one after its `JFIF` header.
     */
    public static function withExif(string $image, string $exif): string
    {
        $at = "\xFF\xE0" === substr($image, 2, 2) ? 4 + Bytes::bigEndian($image, 4, 2) : 2;

        return substr($image, 0, $at)."\xFF\xE1".pack('n', \strlen($exif) + 8).self::EXIF.$exif.substr($image, $at);
    }

    /**
     * Where the entropy-coded bytes of a scan end: at the first marker that is neither a stuffed `0xFF 0x00` nor a
     * restart marker `RSTn` (ITU T.81, B.1.1.5 and F.1.2.3); `null` when the file ends first.
     */
    private static function markerAfterScan(string $image, int $offset): ?int
    {
        $length = \strlen($image);

        while (false !== ($marker = strpos($image, "\xFF", $offset)) && $marker + 1 < $length) {
            $code = \ord($image[$marker + 1]);

            if (0x00 !== $code && ($code < 0xD0 || $code > 0xD7)) {
                return $marker;
            }

            $offset = $marker + 2;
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
