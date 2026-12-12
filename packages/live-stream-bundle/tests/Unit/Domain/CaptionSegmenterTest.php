<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Tests\Unit\Domain;

use Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream;
use Phil\LiveStreamBundle\Domain\Service\CaptionSegmenter;
use Phil\TimedText\Cue;
use Phil\TimedText\StylePolicy;
use Phil\TimedText\Track;
use Phil\TimedText\WebVtt\WebVttWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CaptionSegmenter::class)]
#[CoversClass(InvalidLiveStream::class)]
final class CaptionSegmenterTest extends TestCase
{
    /**
     * A viewer who joins at the second segment sees the line being spoken, though a long silence follows it.
     */
    public function testALineAcrossABoundaryIsInEverySegmentItShowsIn(): void
    {
        $captions = new Track([new Cue(1000, 3000, 'Welcome.'), new Cue(4000, 8000, 'The ruins of Arrakeen.'), new Cue(20000, 21000, 'Again.')]);

        $segments = new CaptionSegmenter()->segments($captions, 6000, 0);

        self::assertSame([
            "WEBVTT\nX-TIMESTAMP-MAP=MPEGTS:900000,LOCAL:00:00:00.000\n\n00:00:01.000 --> 00:00:03.000\nWelcome.\n\n00:00:04.000 --> 00:00:08.000\nThe ruins of Arrakeen.\n",
            "WEBVTT\nX-TIMESTAMP-MAP=MPEGTS:900000,LOCAL:00:00:00.000\n\n00:00:04.000 --> 00:00:08.000\nThe ruins of Arrakeen.\n",
            "WEBVTT\nX-TIMESTAMP-MAP=MPEGTS:900000,LOCAL:00:00:00.000\n",
            "WEBVTT\nX-TIMESTAMP-MAP=MPEGTS:900000,LOCAL:00:00:00.000\n\n00:00:20.000 --> 00:00:21.000\nAgain.\n",
        ], $segments);
    }

    public function testTheStreamCanRunPastTheLastLine(): void
    {
        $segments = new CaptionSegmenter()->segments(new Track([new Cue(0, 1000, 'Hi.')]), 6000, 12001, 0);

        self::assertCount(3, $segments);
        self::assertSame("WEBVTT\nX-TIMESTAMP-MAP=MPEGTS:0,LOCAL:00:00:00.000\n", $segments[2]);
        self::assertCount(2, new CaptionSegmenter()->segments(new Track([new Cue(0, 1000, 'Hi.')]), 6000, 12000));
        self::assertSame([], new CaptionSegmenter()->segments(new Track(), 6000, 0));
    }

    public function testTheHeaderStaysOnItsLine(): void
    {
        $captions = new Track([new Cue(0, 1000, 'Hi.')], styles: ['::cue { color: yellow }'], header: '- live');

        self::assertSame("WEBVTT - live\nX-TIMESTAMP-MAP=MPEGTS:900000,LOCAL:00:00:00.000\n\n00:00:00.000 --> 00:00:01.000\nHi.\n", new CaptionSegmenter(new WebVttWriter(StylePolicy::Drop))->segments($captions, 6000, 0)[0]);
    }

    public function testTheSubtitlePlaylistOfAStreamOnTheAir(): void
    {
        self::assertSame(<<<'M3U8'
            #EXTM3U
            #EXT-X-VERSION:3
            #EXT-X-TARGETDURATION:7
            #EXT-X-MEDIA-SEQUENCE:0
            #EXT-X-PLAYLIST-TYPE:EVENT
            #EXTINF:6.500,
            subs/0.vtt
            #EXTINF:6.500,
            subs/1.vtt
            #EXTINF:0.042,
            subs/2.vtt

            M3U8, new CaptionSegmenter()->playlist(13042, 6500, 'subs/{n}.vtt', false));
    }

    public function testTheSubtitlePlaylistOfARecording(): void
    {
        self::assertSame(
            "#EXTM3U\n#EXT-X-VERSION:3\n#EXT-X-TARGETDURATION:6\n#EXT-X-MEDIA-SEQUENCE:0\n#EXT-X-PLAYLIST-TYPE:VOD\n#EXTINF:6.000,\nsub-0.vtt?v=2\n#EXT-X-ENDLIST\n",
            new CaptionSegmenter()->playlist(6000, 6000, 'sub-{n}.vtt?v=2', true),
        );
    }

    public function testTheTargetDurationIsRoundedUp(): void
    {
        self::assertStringContainsString("#EXT-X-TARGETDURATION:7\n", new CaptionSegmenter()->playlist(6001, 6001, '{n}.vtt', true));
        self::assertStringContainsString("#EXTINF:6.001,\n", new CaptionSegmenter()->playlist(6001, 6001, '{n}.vtt', true));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badTemplates(): iterable
    {
        yield 'no index' => ['sub.vtt'];
        yield 'two indexes' => ['{n}/{n}.vtt'];
        yield 'a space' => ['sub {n}.vtt'];
        yield 'a newline' => ["sub-{n}.vtt\n#EXT-X-ENDLIST"];
        yield 'a hash' => ['#sub-{n}.vtt'];
    }

    #[DataProvider('badTemplates')]
    public function testTheTemplateOfTheSegments(string $template): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('A segment address template holds "{n}" once, and no space and no "#".'));

        new CaptionSegmenter()->playlist(6000, 6000, $template, true);
    }

    public function testASegmentLastsASecondAtLeast(): void
    {
        self::assertCount(1, new CaptionSegmenter()->segments(new Track(), 1000, 1000));

        $this->expectExceptionObject(InvalidLiveStream::because('A segment lasts a second at least.'));

        new CaptionSegmenter()->segments(new Track(), 999, 1000);
    }

    public function testTheLengthIsNotNegative(): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('A rendition is 0 to 100000 segments long.'));

        new CaptionSegmenter()->playlist(-1, 6000, '{n}.vtt', true);
    }

    public function testTheNumberOfSegmentsIsBounded(): void
    {
        self::assertSame(CaptionSegmenter::MAX_SEGMENTS, substr_count(new CaptionSegmenter()->playlist(100_000_000, 1000, '{n}.vtt', true), '#EXTINF'));

        $this->expectExceptionObject(InvalidLiveStream::because('A rendition is 0 to 100000 segments long.'));

        new CaptionSegmenter()->playlist(100_000_001, 1000, '{n}.vtt', true);
    }

    public function testTheMpegTsTimestampIsNotNegative(): void
    {
        $this->expectExceptionObject(InvalidLiveStream::because('An MPEG-TS timestamp is not negative.'));

        new CaptionSegmenter()->segments(new Track(), 6000, 6000, -1);
    }
}
