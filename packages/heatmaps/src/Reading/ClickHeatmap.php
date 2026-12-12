<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Reading;

/**
 * A click map as it may be shown: cells that never overlap, each reached by at least the threshold of page views.
 */
final readonly class ClickHeatmap
{
    /**
     * @param int|null        $pageViews the page views with a counted click, or `null` when under the threshold
     * @param list<ShownCell> $cells
     */
    public function __construct(
        public ?int $pageViews,
        public array $cells,
    ) {
    }

    public function isWithheld(): bool
    {
        return null === $this->pageViews;
    }

    /**
     * The count of the busiest cell, against which a renderer scales the others; 0 for a withheld map.
     */
    public function busiest(): int
    {
        return max([0, ...array_map(static fn (ShownCell $shown): int => $shown->pageViews, $this->cells)]);
    }
}
