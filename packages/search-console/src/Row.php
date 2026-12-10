<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

/**
 * One row of a search analytics report: its keys, one per dimension of the query, and its clicks, impressions, click
 * rate and average position. The keys are kept exactly as Google gives them — a page address is not normalized, a
 * query is not folded — so that the application decides how to merge them, and keeps both.
 *
 * A provisional row counts a day, or an hour, Google has not closed: its figures may still change, and the application
 * that copies rows replaces it at its next copy.
 */
final readonly class Row
{
    /**
     * @param array<string, string> $keys by the name of their dimension, in the order of the query
     */
    public function __construct(
        public array $keys,
        public int $clicks,
        public int $impressions,
        public float $ctr,
        public float $position,
        public bool $provisional = false,
    ) {
    }

    /**
     * The row's key for a dimension, or null when the query did not group by it.
     */
    public function key(Dimension $dimension): ?string
    {
        return $this->keys[$dimension->value] ?? null;
    }
}
