<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Store;

use Phil\Heatmaps\Grid\GridCell;
use Phil\Heatmaps\Period\HeatmapPeriod;
use Phil\Heatmaps\ScrollBand;

/**
 * Where the counts of the maps are kept: a number per cell and per scroll band, and nothing of what produced it.
 *
 * Counts are kept whole; the small-number rule applies when they are read.
 */
interface HeatmapStore
{
    /**
     * Adds one page view, at once: one to each cell, which come without repeats, and one to its scroll band.
     *
     * @param list<GridCell> $cells
     */
    public function add(HeatmapKey $key, array $cells, ?ScrollBand $scroll): void;

    /**
     * @return array<string, int> the page views that reached each cell, by {@see GridCell::toString()}; a cell no page
     *                            view reached is absent
     */
    public function cellCounts(HeatmapKey $key): array;

    /**
     * @return array<int, int> the page views whose deepest band was each band, by {@see ScrollBand::$index}
     */
    public function scrollCounts(HeatmapKey $key): array;

    /**
     * Forgets the counts of a site for every period that starts before the given one.
     */
    public function forgetBefore(string $site, HeatmapPeriod $period): void;
}
