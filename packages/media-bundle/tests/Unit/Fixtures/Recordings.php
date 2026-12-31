<?php

declare(strict_types=1);

namespace Phil\MediaBundle\Tests\Unit\Fixtures;

use Generator;

/**
 * Recordings and films reduced to the header that finfo reads.
 */
final class Recordings
{
    private const string PADDING = "\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0\0";

    public const string MP3 = "ID3\x04\0\0\0\0\0\0\xFF\xFB\x90\x64".self::PADDING;

    /**
     * @return Generator<string, array{string, string, string, string}> the extension, the bytes, the type found, the type served
     */
    public static function played(): Generator
    {
        yield 'mp3' => ['mp3', self::MP3, 'audio/mpeg', 'audio/mpeg'];
        yield 'wav' => ['wav', "RIFF\x24\0\0\0WAVEfmt \x10\0\0\0\x01\0\x01\0\x44\xAC\0\0\x88\x58\x01\0\x02\0\x10\0data\0\0\0\0", 'audio/x-wav', 'audio/wav'];
        yield 'm4a' => ['m4a', "\0\0\0\x20ftypM4A \0\0\0\0M4A mp42isom\0\0\0\0".self::PADDING, 'audio/x-m4a', 'audio/mp4'];
        yield 'flac' => ['flac', "fLaC\0\0\0\x22\x10\0\x10\0\0\0\0\0\0\0\x0A\xC4\x42\xF0".self::PADDING, 'audio/flac', 'audio/flac'];
        yield 'ogg' => ['ogg', "OggS\0\x02".str_repeat("\0", 20)."\x01\x1E\x01vorbis".self::PADDING, 'audio/ogg', 'audio/ogg'];
        yield 'aac' => ['aac', "\xFF\xF1\x50\x80\x02\x1F\xFC".self::PADDING, 'audio/x-hx-aac-adts', 'audio/aac'];
        yield 'mp4' => ['mp4', "\0\0\0\x20ftypisom\0\0\x02\0isomiso2avc1mp41".self::PADDING, 'video/mp4', 'video/mp4'];
        yield 'm4v' => ['m4v', "\0\0\0\x20ftypM4V \0\0\0\0M4V mp42isom\0\0\0\0".self::PADDING, 'video/x-m4v', 'video/mp4'];
        yield 'webm' => ['webm', "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\xF7\x81\x01\x42\xF2\x81\x04\x42\xF3\x81\x08\x42\x82\x84webm\x42\x87\x81\x04".self::PADDING, 'video/webm', 'video/webm'];
    }
}
