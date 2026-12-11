<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Preview;

/**
 * The format and the size of a PNG or JPEG image, read from its header: the page writes them on each `img`, so the
 * page does not move as the images arrive.
 */
final readonly class ImageSize
{
    private const string PNG_SIGNATURE = "\x89PNG\r\n\x1A\n";

    private function __construct(
        public ImageFormat $format,
        public int $width,
        public int $height,
    ) {
    }

    /**
     * The size of a PNG or a baseline or progressive JPEG; null for anything else, or a header cut short.
     */
    public static function read(string $bytes): ?self
    {
        if (str_starts_with($bytes, self::PNG_SIGNATURE)) {
            return self::png($bytes);
        }

        return str_starts_with($bytes, "\xFF\xD8") ? self::jpeg($bytes) : null;
    }

    /**
     * PNG, 11.2.2: IHDR is the first chunk, its width and height the first two of its 4-byte big-endian fields.
     */
    private static function png(string $bytes): ?self
    {
        if (24 > \strlen($bytes) || 'IHDR' !== substr($bytes, 12, 4)) {
            return null;
        }
        /** @var array{width: int, height: int} $header */
        $header = unpack('Nwidth/Nheight', $bytes, 16);

        return self::sized(ImageFormat::Png, $header['width'], $header['height']);
    }

    /**
     * ITU T.81, B.1.1: segments follow the SOI marker, each a marker then its length; the first start-of-frame segment
     * gives the height, then the width, after its precision byte. Markers C4 (Huffman tables), C8 (reserved) and CC
     * (arithmetic coding) fall in the range of frames but are not.
     */
    private static function jpeg(string $bytes): ?self
    {
        $length = \strlen($bytes);
        $offset = 2;
        // A frame takes nine bytes from its marker to the end of its width: with fewer left, none can follow.
        while ($offset + 9 <= $length) {
            if ("\xFF" !== $bytes[$offset]) {
                return null;
            }
            $marker = \ord($bytes[$offset + 1]);
            // A fill byte, then markers that stand alone, without a length: TEM and the restart markers.
            if (0xFF === $marker) {
                ++$offset;

                continue;
            }
            if (0x01 === $marker || ($marker >= 0xD0 && $marker <= 0xD7)) {
                $offset += 2;

                continue;
            }
            $isFrame = $marker >= 0xC0 && $marker <= 0xCF && !\in_array($marker, [0xC4, 0xC8, 0xCC], true);
            if ($isFrame) {
                /** @var array{height: int, width: int} $frame */
                $frame = unpack('nheight/nwidth', $bytes, $offset + 5);

                return self::sized(ImageFormat::Jpeg, $frame['width'], $frame['height']);
            }
            /** @var array{size: int} $segment */
            $segment = unpack('nsize', $bytes, $offset + 2);
            $offset += 2 + $segment['size'];
        }

        return null;
    }

    private static function sized(ImageFormat $format, int $width, int $height): ?self
    {
        return $width > 0 && $height > 0 ? new self($format, $width, $height) : null;
    }
}
