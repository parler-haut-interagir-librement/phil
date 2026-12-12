<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\ValueObject;

/**
 * One segment of a recording, in milliseconds from its start; a gap is a segment the playlist declares missing
 * (`EXT-X-GAP`), which keeps its place and its length in the timeline.
 */
final readonly class RecordedSegment
{
    public function __construct(
        public int $start,
        public int $duration,
        public bool $gap,
    ) {
    }

    public function end(): int
    {
        return $this->start + $this->duration;
    }
}
