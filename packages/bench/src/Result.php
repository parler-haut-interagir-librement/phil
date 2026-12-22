<?php

declare(strict_types=1);

namespace Phil\Bench;

/**
 * The most stable series of a variant, among those its attempts measured.
 */
final readonly class Result
{
    /**
     * @param bool $stable whether the relative deviation of the series is within the threshold of the run
     */
    public function __construct(
        public Variant $variant,
        public Series $series,
        public int $attempts,
        public bool $stable,
    ) {
    }
}
