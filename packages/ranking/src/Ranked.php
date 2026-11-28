<?php

declare(strict_types=1);

namespace Phil\Ranking;

/**
 * An entry in its place in a sorted list.
 */
final readonly class Ranked
{
    /**
     * @param Entry $entry    the entry
     * @param float $key      its key in the sort, higher first
     * @param int   $position its place in the list, from 1
     */
    public function __construct(
        public Entry $entry,
        public float $key,
        public int $position,
    ) {
    }
}
