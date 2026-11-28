<?php

declare(strict_types=1);

namespace Phil\Ranking;

/**
 * Why an entry has its key: the terms of the formula, named, in the order the formula reads them, so that an
 * application can show members how a list is sorted.
 */
final readonly class Explanation
{
    /**
     * @param Sort                     $sort  the sort explained
     * @param float                    $key   the entry's key in that sort
     * @param array<string, float|int> $terms the terms of the formula, by name
     */
    public function __construct(
        public Sort $sort,
        public float $key,
        public array $terms,
    ) {
    }
}
