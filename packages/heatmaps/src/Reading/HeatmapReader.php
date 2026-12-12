<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Reading;

use Phil\Heatmaps\Grid\GridCell;
use Phil\Heatmaps\HeatmapPlan;
use Phil\Heatmaps\ScrollBand;
use Phil\Heatmaps\Store\HeatmapKey;
use Phil\Heatmaps\Store\HeatmapStore;

/**
 * The small-number rule, applied **when a map is read**, so that no shown number, nor any difference between two
 * shown numbers, counts fewer page views than the threshold.
 *
 * - Clicks: a cell is split into its four children only when every child some page view reached meets the
 *   threshold; otherwise it is shown whole. Shown cells never overlap, so no parent minus its children gives away a
 *   small count. A map whose whole page is under the threshold is withheld.
 * - Scroll: the bands are grouped from the bottom of the page up until each group meets the threshold, and only the
 *   group boundaries are shown; what stays under it at the top joins the group above.
 *
 * The period is the one the plan fixed, never a range: overlapping ranges would give away the small counts by
 * difference.
 */
final readonly class HeatmapReader
{
    public function __construct(
        private HeatmapStore $store,
    ) {
    }

    public function clicks(HeatmapKey $key, HeatmapPlan $plan): ClickHeatmap
    {
        $counts = $this->store->cellCounts($key);
        $page = GridCell::page();
        $pageViews = $counts[$page->toString()] ?? null;

        if (null === $pageViews || !$plan->threshold->isMetBy($pageViews)) {
            return new ClickHeatmap(null, []);
        }

        return new ClickHeatmap($pageViews, $this->shown($page, $pageViews, $counts, $plan));
    }

    /**
     * @param array<string, int> $counts
     *
     * @return list<ShownCell>
     */
    private function shown(GridCell $cell, int $pageViews, array $counts, HeatmapPlan $plan): array
    {
        if ($cell->level < $plan->finestLevel) {
            $reached = [];

            foreach ($cell->children() as $child) {
                if (isset($counts[$child->toString()])) {
                    $reached[] = [$child, $counts[$child->toString()]];
                }
            }

            if ([] !== $reached && array_all($reached, static fn (array $child): bool => $plan->threshold->isMetBy($child[1]))) {
                return array_merge(...array_map(fn (array $child): array => $this->shown($child[0], $child[1], $counts, $plan), $reached));
            }
        }

        return [new ShownCell($cell, $pageViews)];
    }

    public function scroll(HeatmapKey $key, HeatmapPlan $plan): ScrollHeatmap
    {
        $threshold = $plan->threshold;
        $counts = $this->store->scrollCounts($key);
        $pageViews = array_sum($counts);

        if (!$threshold->isMetBy($pageViews)) {
            return new ScrollHeatmap(null, []);
        }

        $steps = [];
        $group = 0;
        $reaching = 0;

        for ($band = ScrollBand::DEEPEST; $band >= 0; --$band) {
            $stopped = $counts[$band] ?? 0;
            $group += $stopped;
            $reaching += $stopped;

            if ($threshold->isMetBy($group)) {
                $steps[] = new ScrollStep(ScrollBand::at($band)->percent(), $reaching);
                $group = 0;
            }
        }

        // A top group under the threshold joins the one under it, which then starts at 0 %.
        if (0 !== $group) {
            array_pop($steps);
        }

        if ([] === $steps || 0 !== array_last($steps)->percent) {
            $steps[] = new ScrollStep(0, $pageViews);
        }

        return new ScrollHeatmap($pageViews, array_reverse($steps));
    }
}
