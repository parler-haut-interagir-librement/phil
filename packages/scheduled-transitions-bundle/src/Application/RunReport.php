<?php

declare(strict_types=1);

namespace Phil\ScheduledTransitionsBundle\Application;

/**
 * What a run did: the transitions applied, those that failed this time, and those found stale.
 */
final readonly class RunReport
{
    public function __construct(
        public int $applied = 0,
        public int $failed = 0,
        public int $stale = 0,
    ) {
    }

    public function plus(self $other): self
    {
        return new self($this->applied + $other->applied, $this->failed + $other->failed, $this->stale + $other->stale);
    }
}
