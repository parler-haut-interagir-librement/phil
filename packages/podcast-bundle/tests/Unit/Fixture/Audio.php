<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Tests\Unit\Fixture;

/**
 * The smallest contents the file command tells apart.
 */
final class Audio
{
    /**
     * Silent frames of MPEG-1 layer III, 128 kbit/s at 44,1 kHz, after an ID3 tag or without one.
     */
    public static function mp3(bool $tagged = true, int $frames = 4): string
    {
        return ($tagged ? "ID3\x04\x00\x00\x00\x00\x00\x00" : '').str_repeat("\xFF\xFB\x90\x00".str_repeat("\x00", 413), $frames);
    }

    /**
     * The first box of an MPEG-4 file, of this brand.
     */
    public static function mp4(string $brand = 'M4A '): string
    {
        return "\x00\x00\x00\x18ftyp".$brand."\x00\x00\x02\x00".$brand.'isom'.str_repeat("\x00", 200);
    }

    public static function png(): string
    {
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==', true);
    }
}
