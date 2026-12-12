<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\Service;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Exception\InvalidPlaylist;
use Phil\LiveStreamBundle\Domain\ValueObject\RecordedSegment;
use Phil\LiveStreamBundle\Domain\ValueObject\Recording;

/**
 * The timeline MediaPlaylistReader builds as it reads, line by line: the tags of the segment being read apply to the
 * segment its address closes.
 *
 * @internal
 */
final class PlaylistTimeline
{
    public const int MAX_SEGMENTS = 100_000;

    // A day per segment, far above any target duration; it keeps every sum of durations an integer.
    public const int MAX_SEGMENT_MILLISECONDS = 86_400_000;

    /** @var list<RecordedSegment> */
    private array $segments = [];

    private int $start = 0;

    private ?int $duration = null;

    private bool $gap = false;

    private ?DateTimeImmutable $dated = null;

    private ?DateTimeImmutable $startedAt = null;

    private bool $complete = false;

    public function duration(int $milliseconds, int $line): void
    {
        if (null !== $this->duration) {
            throw InvalidPlaylist::atLine($line, 'two #EXTINF tags without a segment between them');
        }

        if ($milliseconds > self::MAX_SEGMENT_MILLISECONDS) {
            throw InvalidPlaylist::atLine($line, 'a segment lasts a day at most');
        }

        $this->duration = $milliseconds;
    }

    public function gap(): void
    {
        $this->gap = true;
    }

    public function date(DateTimeImmutable $instant): void
    {
        $this->dated = $instant;
    }

    public function end(): void
    {
        $this->complete = true;
    }

    public function segment(int $line): void
    {
        if (null === $this->duration) {
            throw InvalidPlaylist::atLine($line, 'a segment without its #EXTINF duration');
        }

        if (self::MAX_SEGMENTS === \count($this->segments)) {
            throw InvalidPlaylist::because(\sprintf('it has more than %d segments', self::MAX_SEGMENTS));
        }

        if ($this->dated instanceof DateTimeImmutable && !$this->startedAt instanceof DateTimeImmutable) {
            // The date belongs to the segment it precedes: the start is that far before it.
            $this->startedAt = $this->dated->modify(\sprintf('-%d milliseconds', $this->start));
        }

        $this->segments[] = new RecordedSegment($this->start, $this->duration, $this->gap);
        $this->start += $this->duration;
        $this->duration = null;
        $this->gap = false;
    }

    public function recording(): Recording
    {
        if (null !== $this->duration) {
            throw InvalidPlaylist::because('the last #EXTINF has no segment');
        }

        return new Recording($this->segments, $this->startedAt, $this->complete);
    }
}
