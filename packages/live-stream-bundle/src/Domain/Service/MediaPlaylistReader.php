<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Service;

use DateMalformedStringException;
use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Exception\InvalidPlaylist;
use Phil\LiveStreamBundle\Domain\ValueObject\Recording;

/**
 * Reads the timeline of an HLS media playlist (RFC 8216 and its second edition): each segment's `EXTINF` duration,
 * `EXT-X-GAP` for a segment declared missing, the first `EXT-X-PROGRAM-DATE-TIME` to date the start, `EXT-X-ENDLIST`.
 * The other tags do not move the timeline and are skipped. A multivariant playlist is refused: its media playlists
 * are the ones that hold the segments.
 */
final readonly class MediaPlaylistReader
{
    public const int MAX_BYTES = 4 * 1024 * 1024;

    /**
     * @throws InvalidPlaylist
     */
    public function read(string $playlist): Recording
    {
        if (\strlen($playlist) > self::MAX_BYTES) {
            throw InvalidPlaylist::because(\sprintf('it is larger than %d bytes', self::MAX_BYTES));
        }

        $lines = explode("\n", $playlist);

        if ('#EXTM3U' !== rtrim($lines[0], "\r")) {
            throw InvalidPlaylist::atLine(1, 'a playlist opens with #EXTM3U');
        }

        $timeline = new PlaylistTimeline();

        // The #EXTM3U line, read again, is a tag that moves nothing.
        foreach ($lines as $index => $line) {
            $this->readLine(rtrim($line, "\r"), $index + 1, $timeline);
        }

        return $timeline->recording();
    }

    private function readLine(string $line, int $number, PlaylistTimeline $timeline): void
    {
        match (true) {
            '' === $line => null,
            str_starts_with($line, '#EXTINF:') => $timeline->duration($this->duration(substr($line, 8), $number), $number),
            '#EXT-X-GAP' === $line => $timeline->gap(),
            str_starts_with($line, '#EXT-X-PROGRAM-DATE-TIME:') => $timeline->date($this->instant(substr($line, 25), $number)),
            '#EXT-X-ENDLIST' === $line => $timeline->end(),
            str_starts_with($line, '#EXT-X-STREAM-INF:'), str_starts_with($line, '#EXT-X-I-FRAME-STREAM-INF:') => throw InvalidPlaylist::atLine($number, 'a multivariant playlist; read one of its media playlists'),
            str_starts_with($line, '#') => null,
            default => $timeline->segment($number),
        };
    }

    /**
     * `<duration>[,<title>]`, a decimal number of seconds, in milliseconds, the digits beyond dropped.
     */
    private function duration(string $value, int $line): int
    {
        if (1 !== preg_match('/^(\d{1,5})(?:\.(\d{1,9}))?(?:,.*)?$/', $value, $matches)) {
            throw InvalidPlaylist::atLine($line, 'an #EXTINF duration is a decimal number of seconds, below 100000');
        }

        return (int) ($matches[1].str_pad(substr($matches[2] ?? '', 0, 3), 3, '0'));
    }

    /**
     * An ISO 8601 date and time with its offset, as `EXT-X-PROGRAM-DATE-TIME` writes it.
     */
    private function instant(string $value, int $line): DateTimeImmutable
    {
        if (1 !== preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d{1,9})?(?:Z|[+-]\d{2}:?\d{2})$/', $value)) {
            throw InvalidPlaylist::atLine($line, 'an #EXT-X-PROGRAM-DATE-TIME is an ISO 8601 date and time with its offset');
        }

        try {
            $instant = new DateTimeImmutable($value);
        } catch (DateMalformedStringException) {
            throw InvalidPlaylist::atLine($line, 'an #EXT-X-PROGRAM-DATE-TIME names a date that does not exist');
        }

        // PHP rolls 2026-02-30 over to March 2 rather than refusing it.
        if ($instant->format('Y-m-d\TH:i:s') !== substr($value, 0, 19)) {
            throw InvalidPlaylist::atLine($line, 'an #EXT-X-PROGRAM-DATE-TIME names a date that does not exist');
        }

        return $instant;
    }
}
