<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Exception\InvalidPlaylist;
use Phil\LiveStreamBundle\Domain\Service\MediaPlaylistReader;
use Phil\LiveStreamBundle\Domain\Service\PlaylistTimeline;
use Phil\LiveStreamBundle\Domain\ValueObject\RecordedSegment;
use Phil\LiveStreamBundle\Domain\ValueObject\Recording;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(MediaPlaylistReader::class)]
#[CoversClass(PlaylistTimeline::class)]
#[CoversClass(InvalidPlaylist::class)]
#[CoversClass(Recording::class)]
#[CoversClass(RecordedSegment::class)]
final class MediaPlaylistReaderTest extends TestCase
{
    public function testTheTimelineOfARecordingWithItsGaps(): void
    {
        $recording = new MediaPlaylistReader()->read(<<<'M3U8'
            #EXTM3U
            #EXT-X-VERSION:9
            #EXT-X-TARGETDURATION:6

            #EXTINF:6.000,
            #EXT-X-PROGRAM-DATE-TIME:2026-12-12T19:02:00.000-05:00
            seg-0.ts
            #EXTINF:5.5004,Intro
            seg-1.ts
            #EXT-X-GAP
            #EXTINF:6,
            seg-2.ts
            #EXT-X-PROGRAM-DATE-TIME:2026-12-12T23:00:00Z
            #EXTINF:0.0005,
            seg-3.ts
            #EXT-X-ENDLIST
            M3U8);

        self::assertEquals([
            new RecordedSegment(0, 6000, false),
            new RecordedSegment(6000, 5500, false),
            new RecordedSegment(11500, 6000, true),
            new RecordedSegment(17500, 0, false),
        ], $recording->segments);
        self::assertEquals(new DateTimeImmutable('2026-12-12T19:02:00-05:00'), $recording->startedAt);
        self::assertTrue($recording->complete);
    }

    public function testTheFirstDateDatesTheStartEvenWhenItComesLater(): void
    {
        $recording = new MediaPlaylistReader()->read("#EXTM3U\r\n#EXTINF:6,\r\na.ts\r\n#EXTINF:4,\r\n#EXT-X-PROGRAM-DATE-TIME:2026-12-12T19:02:06.250Z\r\nb.ts\r\n");

        self::assertSame('2026-12-12T19:02:00.250+00:00', $recording->startedAt?->format('Y-m-d\TH:i:s.vP'));
        self::assertFalse($recording->complete);
        self::assertSame(10000, $recording->duration());
    }

    public function testAnUndatedOpenPlaylist(): void
    {
        $recording = new MediaPlaylistReader()->read("#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:4\n#EXTINF:6.0019,\na.ts");

        self::assertNull($recording->startedAt);
        self::assertSame(6001, $recording->duration());
        self::assertSame([], new MediaPlaylistReader()->read('#EXTM3U')->segments);
    }

    public function testTheDateNearestTheFirstSegmentDatesIt(): void
    {
        $recording = new MediaPlaylistReader()->read("#EXTM3U\n#EXT-X-PROGRAM-DATE-TIME:2026-12-12T19:00:00Z\n#EXT-X-PROGRAM-DATE-TIME:2026-12-12T19:02:00Z\n#EXTINF:6,\na.ts");

        self::assertEquals(new DateTimeImmutable('2026-12-12T19:02:00Z'), $recording->startedAt);
    }

    public function testADateAfterTheLastSegmentDatesNothing(): void
    {
        self::assertNull(new MediaPlaylistReader()->read("#EXTM3U\n#EXTINF:6,\na.ts\n#EXT-X-PROGRAM-DATE-TIME:2026-12-12T19:02:06Z")->startedAt);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidPlaylists(): iterable
    {
        yield 'no header' => ["#EXTINF:6,\na.ts", 'The playlist is invalid at line 1: a playlist opens with #EXTM3U.'];
        yield 'a blank first line' => ["\n#EXTM3U", 'The playlist is invalid at line 1: a playlist opens with #EXTM3U.'];
        yield 'two durations' => ["#EXTM3U\n#EXTINF:6,\n#EXTINF:6,\na.ts", 'The playlist is invalid at line 3: two #EXTINF tags without a segment between them.'];
        yield 'a segment without a duration' => ["#EXTM3U\n#EXTINF:6,\na.ts\nb.ts", 'The playlist is invalid at line 4: a segment without its #EXTINF duration.'];
        yield 'a duration without a segment' => ["#EXTM3U\n#EXTINF:6,", 'The playlist is invalid: the last #EXTINF has no segment.'];
        yield 'a multivariant playlist' => ["#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=1\nlow.m3u8", 'The playlist is invalid at line 2: a multivariant playlist; read one of its media playlists.'];
        yield 'an I-frame playlist list' => ["#EXTM3U\n#EXT-X-I-FRAME-STREAM-INF:BANDWIDTH=1,URI=\"i.m3u8\"", 'The playlist is invalid at line 2: a multivariant playlist; read one of its media playlists.'];
        yield 'a negative duration' => ["#EXTM3U\n#EXTINF:-6,\na.ts", 'The playlist is invalid at line 2: an #EXTINF duration is a decimal number of seconds, below 100000.'];
        yield 'an exponent' => ["#EXTM3U\n#EXTINF:6e3,\na.ts", 'The playlist is invalid at line 2: an #EXTINF duration is a decimal number of seconds, below 100000.'];
        yield 'six digits' => ["#EXTM3U\n#EXTINF:100000,\na.ts", 'The playlist is invalid at line 2: an #EXTINF duration is a decimal number of seconds, below 100000.'];
        yield 'ten decimals' => ["#EXTM3U\n#EXTINF:6.0000000001,\na.ts", 'The playlist is invalid at line 2: an #EXTINF duration is a decimal number of seconds, below 100000.'];
        yield 'a dot alone' => ["#EXTM3U\n#EXTINF:6.,\na.ts", 'The playlist is invalid at line 2: an #EXTINF duration is a decimal number of seconds, below 100000.'];
        yield 'text before the number' => ["#EXTM3U\n#EXTINF:x6,\na.ts", 'The playlist is invalid at line 2: an #EXTINF duration is a decimal number of seconds, below 100000.'];
        yield 'more than a day' => ["#EXTM3U\n#EXTINF:86400.001,\na.ts", 'The playlist is invalid at line 2: a segment lasts a day at most.'];
        yield 'a date without its offset' => ["#EXTM3U\n#EXT-X-PROGRAM-DATE-TIME:2026-12-12T19:02:00\n#EXTINF:6,\na.ts", 'The playlist is invalid at line 2: an #EXT-X-PROGRAM-DATE-TIME is an ISO 8601 date and time with its offset.'];
        yield 'text after the date' => ["#EXTM3U\n#EXT-X-PROGRAM-DATE-TIME:2026-12-12T19:02:00Zjunk", 'The playlist is invalid at line 2: an #EXT-X-PROGRAM-DATE-TIME is an ISO 8601 date and time with its offset.'];
        yield 'text before the date' => ["#EXTM3U\n#EXT-X-PROGRAM-DATE-TIME:x2026-12-12T19:02:00Z", 'The playlist is invalid at line 2: an #EXT-X-PROGRAM-DATE-TIME is an ISO 8601 date and time with its offset.'];
        yield 'a thirteenth month' => ["#EXTM3U\n#EXT-X-PROGRAM-DATE-TIME:2026-13-01T00:00:00Z", 'The playlist is invalid at line 2: an #EXT-X-PROGRAM-DATE-TIME names a date that does not exist.'];
        yield 'February 30' => ["#EXTM3U\n#EXT-X-PROGRAM-DATE-TIME:2026-02-30T00:00:00Z", 'The playlist is invalid at line 2: an #EXT-X-PROGRAM-DATE-TIME names a date that does not exist.'];
    }

    #[DataProvider('invalidPlaylists')]
    public function testAnInvalidPlaylist(string $playlist, string $message): void
    {
        $this->expectExceptionObject(new InvalidPlaylist($message));

        new MediaPlaylistReader()->read($playlist);
    }

    public function testADayIsTheLongestSegment(): void
    {
        self::assertSame(86_400_000, new MediaPlaylistReader()->read("#EXTM3U\n#EXTINF:86400,\na.ts")->duration());
    }

    public function testTheSizeIsBoundedBeforeReading(): void
    {
        $this->expectExceptionObject(InvalidPlaylist::because('it is larger than 4194304 bytes'));

        new MediaPlaylistReader()->read("#EXTM3U\n".str_repeat('#', MediaPlaylistReader::MAX_BYTES - 7));
    }

    public function testTheLargestPlaylistIsRead(): void
    {
        self::assertSame([], new MediaPlaylistReader()->read("#EXTM3U\n".str_repeat('#', MediaPlaylistReader::MAX_BYTES - 8))->segments);
    }

    public function testTheNumberOfSegmentsIsBounded(): void
    {
        $segment = "#EXTINF:1,\na\n";
        $reader = new MediaPlaylistReader();

        self::assertCount(PlaylistTimeline::MAX_SEGMENTS, $reader->read("#EXTM3U\n".str_repeat($segment, PlaylistTimeline::MAX_SEGMENTS))->segments);

        $this->expectExceptionObject(InvalidPlaylist::because('it has more than 100000 segments'));

        $reader->read("#EXTM3U\n".str_repeat($segment, PlaylistTimeline::MAX_SEGMENTS + 1));
    }
}
