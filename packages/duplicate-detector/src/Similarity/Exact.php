<?php

declare(strict_types=1);

namespace Phil\DuplicateDetector\Similarity;

/**
 * 1.0 when both values are the same, byte for byte, 0.0 otherwise: for identifiers, postal codes, dates.
 */
final readonly class Exact implements SimilarityInterface
{
    public function compare(string $left, string $right): float
    {
        return $left === $right ? 1.0 : 0.0;
    }
}
