<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector;

use Phil\DuplicateDetector\Exception\InvalidConfiguration;

/**
 * Where the score of a comparison, in bits, turns into a verdict: from `$duplicate`, a duplicate; from `$review`, a
 * pair to review; below, distinct. Each bit doubles the odds that both records are the same thing.
 */
final readonly class Thresholds
{
    public function __construct(
        public float $duplicate = 10.0,
        public float $review = 4.0,
    ) {
        if (!is_finite($duplicate) || !is_finite($review) || $duplicate <= $review) {
            throw InvalidConfiguration::because(\sprintf('the threshold of duplicates is finite and above the threshold of review; got %s and %s', InvalidConfiguration::number($duplicate), InvalidConfiguration::number($review)));
        }
    }

    public function verdict(float $score): Verdict
    {
        if ($score >= $this->duplicate) {
            return Verdict::Duplicate;
        }

        return $score >= $this->review ? Verdict::Review : Verdict::Distinct;
    }
}
