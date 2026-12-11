<?php

declare(strict_types=1);

namespace Phil\DocumentPreview\Tests\Unit\Fixture;

/**
 * Image headers written by hand: enough of a PNG or a JPEG for its size to be read, and nothing else.
 */
final class Images
{
    public static function png(int $width, int $height): string
    {
        return "\x89PNG\r\n\x1A\n\0\0\0\x0DIHDR".pack('NN', $width, $height)."\x08\x02\0\0\0";
    }

    /**
     * @param int<0, 255> $frame the start-of-frame marker: C0 baseline, C2 progressive
     */
    public static function jpeg(int $width, int $height, int $frame = 0xC0, string $before = ''): string
    {
        return "\xFF\xD8".self::segment(0xE0, "JFIF\0\x01\x01\0\0\x01\0\x01\0\0").$before.self::segment($frame, "\x08".pack('nn', $height, $width)."\x03\x01\x22\0");
    }

    /**
     * @param int<0, 255> $marker
     */
    public static function segment(int $marker, string $payload): string
    {
        return "\xFF".\chr($marker).pack('n', 2 + \strlen($payload)).$payload;
    }
}
