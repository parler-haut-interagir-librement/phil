<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Similarity;

/**
 * How alike two values are, from 0.0 (nothing in common) to 1.0 (the same), the same either way round.
 *
 * Both values are UTF-8, normalized by the rule and never empty.
 */
interface SimilarityInterface
{
    public function compare(string $left, string $right): float;
}
