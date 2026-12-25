<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Application\Xmp;

/**
 * An XMP packet in a PNG image: an uncompressed `iTXt` chunk of keyword `XML:com.adobe.xmp` right after the `IHDR`
 * header; the chunks of metadata already there — `eXIf`, `tIME` and the text chunks `tEXt`, `zTXt` and `iTXt` —
 * dropped. The other chunks, the colour profile of `iCCP` among them, are kept as they are.
 *
 * @internal
 */
final class PngXmp
{
    private const string SIGNATURE = "\x89PNG\r\n\x1A\n";

    private const string KEYWORD = 'XML:com.adobe.xmp';

    private const array DROPPED = ['eXIf', 'tIME', 'tEXt', 'zTXt', 'iTXt'];

    /** The ancillary chunks a stripped image keeps: those that decide how it is drawn. */
    private const array DRAWN = ['tRNS', 'gAMA', 'cHRM', 'sRGB', 'iCCP', 'cICP', 'mDCv', 'cLLi', 'sBIT', 'bKGD', 'hIST', 'pHYs', 'sPLT', 'acTL', 'fcTL', 'fdAT'];

    /**
     * The image with the packet, or `null` when it is not a PNG image the writer reads.
     */
    public static function write(string $image, string $packet): ?string
    {
        if (!str_starts_with($image, self::SIGNATURE)) {
            return null;
        }

        $written = self::SIGNATURE;
        $rest = substr($image, 8);
        $first = true;

        // Each chunk is cut off the rest of the file: a chunk that runs past it, or a file that ends before `IEND`, is refused.
        while ('' !== $rest) {
            $length = 12 + Bytes::bigEndian($rest, 0, 4);
            $type = substr($rest, 4, 4);

            if ($length > \strlen($rest)) {
                return null;
            }

            $chunk = substr($rest, 0, $length);
            $rest = substr($rest, $length);

            if ($first) {
                if ('IHDR' !== $type) {
                    return null;
                }

                $chunk .= self::chunk('iTXt', self::KEYWORD."\0\0\0\0\0".$packet);
            } elseif ('IEND' === $type) {
                return $written.$chunk;
            } elseif (\in_array($type, self::DROPPED, true)) {
                $chunk = '';
            }

            $first = false;
            $written .= $chunk;
        }

        return null;
    }

    /**
     * The image with the critical chunks and the ancillary chunks that decide how it is drawn — transparency, colour
     * space and profile, gamma, background, pixel size, the frames of an animation — and no other: `eXIf`, the text
     * chunks, `tIME`, and any private or unknown ancillary chunk are dropped, and whatever follows `IEND` is cut off.
     * `null` when it is not a PNG image the reader follows to its end.
     */
    public static function strip(string $image): ?string
    {
        if (!str_starts_with($image, self::SIGNATURE)) {
            return null;
        }

        $kept = self::SIGNATURE;
        $offset = 8;
        $total = \strlen($image);

        // Each chunk is read until `IEND`: one that runs past the file, the end of the file among them, is refused.
        while (true) {
            $length = 12 + Bytes::bigEndian($image, $offset, 4);
            $type = substr($image, $offset + 4, 4);

            if ($offset + $length > $total) {
                return null;
            }

            // A critical chunk starts with an upper-case letter: a decoder cannot draw the image without it.
            if (\in_array($type, self::DRAWN, true) || 1 === preg_match('/^[A-Z]/', $type)) {
                $kept .= substr($image, $offset, $length);
            }

            if ('IEND' === $type) {
                return $kept;
            }

            $offset += $length;
        }
    }

    /**
     * The TIFF structure of the `eXIf` chunk, wherever it is; empty without one.
     */
    public static function exif(string $image): string
    {
        $offset = 8;

        while ('' !== ($type = substr($image, $offset + 4, 4)) && 'IEND' !== $type) {
            $length = Bytes::bigEndian($image, $offset, 4);

            if ('eXIf' === $type) {
                return substr($image, $offset + 8, $length);
            }

            $offset += 12 + $length;
        }

        return '';
    }

    /**
     * An image without EXIF, given this one after its header, `IHDR`, always 13 bytes long.
     */
    public static function withExif(string $image, string $exif): string
    {
        return substr($image, 0, 33).self::chunk('eXIf', $exif).substr($image, 33);
    }

    private static function chunk(string $type, string $data): string
    {
        return pack('N', \strlen($data)).$type.$data.pack('N', crc32($type.$data));
    }
}
