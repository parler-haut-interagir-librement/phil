<?php

declare(strict_types=1);

namespace Phil\LiveStreamBundle\Domain\ValueObject;

/**
 * An interruption of a recording, `[from, to)` in milliseconds from its start: consecutive missing segments, as one.
 */
final readonly class Gap
{
    public function __construct(
        public int $from,
        public int $to,
    ) {
    }

    public function duration(): int
    {
        return $this->to - $this->from;
    }
}
