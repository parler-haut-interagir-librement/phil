<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Service;

use Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream;
use Phil\TimedText\Track;
use Phil\TimedText\WebVtt\WebVttWriter;

/**
 * Cuts a caption track into the WebVTT segments of an HLS subtitle rendition, and writes its media playlist. A cue
 * that runs across a boundary is repeated in every segment it is shown in, so that a viewer who joins mid-stream sees
 * the line already being spoken, even when a long silence follows it; players drop the repeats, which carry the same
 * timing and text.
 */
final readonly class CaptionSegmenter
{
    // 10 seconds on the 90 kHz MPEG-TS clock, where encoders such as FFmpeg start a stream's first segment.
    public const int DEFAULT_MPEG_TS = 900_000;

    public const int MAX_SEGMENTS = 100_000;

    public function __construct(private WebVttWriter $writer = new WebVttWriter())
    {
    }

    /**
     * The WebVTT file of each segment, in order, enough of them to cover the longer of the track and `$total`.
     *
     * @param int $segmentDuration in milliseconds, the length of every segment but the last
     * @param int $total           in milliseconds, the length of the stream, which may run past the last cue
     * @param int $mpegTs          the MPEG-TS timestamp the stream's time 0 maps to (`X-TIMESTAMP-MAP`)
     *
     * @return list<string>
     */
    public function segments(Track $captions, int $segmentDuration, int $total, int $mpegTs = self::DEFAULT_MPEG_TS): array
    {
        if ($mpegTs < 0) {
            throw InvalidLiveStream::because('An MPEG-TS timestamp is not negative.');
        }

        $count = $this->count(max($captions->duration(), $total), $segmentDuration);
        $files = [];

        for ($index = 0; $index < $count; ++$index) {
            $from = $index * $segmentDuration;
            $vtt = $this->writer->write($captions->withCues($captions->between($from, $from + $segmentDuration)));
            // The header line HLS reads to place the cues on the media timeline (RFC 8216, section 3.5).
            $files[] = substr_replace($vtt, "\nX-TIMESTAMP-MAP=MPEGTS:".$mpegTs.',LOCAL:00:00:00.000', strcspn($vtt, "\n"), 0);
        }

        return $files;
    }

    /**
     * The media playlist of the subtitle rendition, its segments named from a template where `{n}` is the index.
     *
     * @param bool $ended whether the stream is over (`EXT-X-ENDLIST`); a live playlist stays open
     */
    public function playlist(int $total, int $segmentDuration, string $uriTemplate, bool $ended): string
    {
        if (1 !== substr_count($uriTemplate, '{n}') || 1 === preg_match('/[\s#]/', $uriTemplate)) {
            throw InvalidLiveStream::because('A segment address template holds "{n}" once, and no space and no "#".');
        }

        $count = $this->count($total, $segmentDuration);
        $lines = [
            '#EXTM3U',
            '#EXT-X-VERSION:3',
            '#EXT-X-TARGETDURATION:'.intdiv($segmentDuration + 999, 1000),
            '#EXT-X-MEDIA-SEQUENCE:0',
            '#EXT-X-PLAYLIST-TYPE:'.($ended ? 'VOD' : 'EVENT'),
        ];

        for ($index = 0; $index < $count; ++$index) {
            $length = min($segmentDuration, $total - $index * $segmentDuration);
            $lines[] = '#EXTINF:'.number_format($length / 1000, 3, '.', '').',';
            $lines[] = str_replace('{n}', (string) $index, $uriTemplate);
        }

        if ($ended) {
            $lines[] = '#EXT-X-ENDLIST';
        }

        return implode("\n", $lines)."\n";
    }

    private function count(int $total, int $segmentDuration): int
    {
        if ($segmentDuration < 1000) {
            throw InvalidLiveStream::because('A segment lasts a second at least.');
        }

        $count = intdiv($total + $segmentDuration - 1, $segmentDuration);

        if ($total < 0 || $count > self::MAX_SEGMENTS) {
            throw InvalidLiveStream::because(\sprintf('A rendition is 0 to %d segments long.', self::MAX_SEGMENTS));
        }

        return $count;
    }
}
