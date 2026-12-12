<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\ValueObject;

use DateTimeImmutable;
use Phil\LiveStreamBundle\Domain\Exception\InvalidLiveStream;

/**
 * The timeline of a recorded stream, read from its HLS media playlist: its segments, the parts declared missing, and
 * the wall-clock instant of its start when the playlist dates its segments (`EXT-X-PROGRAM-DATE-TIME`). A missing part
 * keeps its length, so that a moment of the stream stays at the same place in the replay.
 */
final readonly class Recording
{
    /**
     * @param list<RecordedSegment> $segments
     * @param bool                  $complete whether the playlist is closed (`EXT-X-ENDLIST`)
     */
    public function __construct(
        public array $segments,
        public ?DateTimeImmutable $startedAt,
        public bool $complete,
    ) {
    }

    public function duration(): int
    {
        return [] === $this->segments ? 0 : array_last($this->segments)->end();
    }

    /**
     * The interruptions, each run of consecutive missing segments as one, in order.
     *
     * @return list<Gap>
     */
    public function gaps(): array
    {
        $gaps = [];
        $from = null;

        foreach ($this->segments as $segment) {
            if (!$segment->gap) {
                $from = null;

                continue;
            }

            if (null === $from) {
                $from = $segment->start;
            } else {
                // The run goes on: its gap so far gives way to the longer one.
                array_pop($gaps);
            }

            $gaps[] = new Gap($from, $segment->end());
        }

        return $gaps;
    }

    /**
     * Where to play from to show a moment: the moment itself when it was recorded, else the start of the first
     * recorded segment after it; null when nothing is recorded from there on.
     */
    public function resumeFrom(int $milliseconds): ?int
    {
        foreach ($this->segments as $segment) {
            if ($segment->gap || $segment->end() <= $milliseconds) {
                continue;
            }

            return max($milliseconds, $segment->start);
        }

        return null;
    }

    /**
     * The place of a wall-clock instant in the recording, such as the moment a question was asked; null when the
     * playlist is not dated, or the instant falls outside the recording.
     */
    public function offsetAt(DateTimeImmutable $instant): ?int
    {
        if (!$this->startedAt instanceof DateTimeImmutable) {
            return null;
        }

        $offset = $this->milliseconds($instant) - $this->milliseconds($this->startedAt);

        return $offset < 0 || $offset >= $this->duration() ? null : $offset;
    }

    /**
     * The media fragment that opens a replay at a place, `t=750` or `t=750.5`, to append after `#`.
     */
    public static function timeFragment(int $milliseconds): string
    {
        if ($milliseconds < 0) {
            throw InvalidLiveStream::because('A place in a recording is not negative.');
        }

        $seconds = intdiv($milliseconds, 1000);
        $rest = $milliseconds % 1000;

        return 0 === $rest ? 't='.$seconds : 't='.$seconds.'.'.rtrim(\sprintf('%03d', $rest), '0');
    }

    private function milliseconds(DateTimeImmutable $instant): int
    {
        return (int) $instant->format('Uv');
    }
}
