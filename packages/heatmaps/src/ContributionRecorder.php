<?php

declare(strict_types=1);

namespace Phil\Heatmaps;

use Phil\Heatmaps\Grid\GridCell;
use Phil\Heatmaps\Period\HeatmapPeriod;
use Phil\Heatmaps\Store\HeatmapKey;
use Phil\Heatmaps\Store\HeatmapStore;
use Psr\Clock\ClockInterface;

/**
 * Turns a contribution into counts.
 *
 * - A browser that sends Do Not Track or Global Privacy Control counts nothing, before its path is even read.
 * - A path is mapped only under a declared route; a click in an excluded area is dropped.
 * - **A page view counts once per cell**, at every level from the whole page down to the finest: each count is then
 *   a number of distinct page views, never of clicks, and many clicks of one page view on one cell cannot reach the
 *   threshold alone.
 */
final readonly class ContributionRecorder
{
    public function __construct(
        private HeatmapStore $store,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param bool $optedOut whether the browser sends `DNT: 1` or `Sec-GPC: 1`, as `PrivacySignals::optOut()` of
     *                       phil/analytics-bundle reads them
     */
    public function record(string $site, HeatmapPlan $plan, Contribution $contribution, DeviceClass $device, bool $optedOut): RecordOutcome
    {
        if ($optedOut) {
            return RecordOutcome::OptedOut;
        }

        $route = $plan->routeOf($contribution->path);

        if (null === $route) {
            return RecordOutcome::UndeclaredRoute;
        }

        $cells = [];

        foreach ($contribution->clicks as $click) {
            if ($plan->excludes($route, $click)) {
                continue;
            }

            for ($level = 0; $level <= $plan->finestLevel; ++$level) {
                $cell = GridCell::containing($click, $level);
                $cells[$cell->toString()] = $cell;
            }
        }

        if ([] === $cells && !$contribution->scroll instanceof ScrollBand) {
            return RecordOutcome::NothingToRecord;
        }

        $key = new HeatmapKey($site, $route, $device, HeatmapPeriod::of($this->clock->now(), $plan->granularity));
        $this->store->add($key, array_values($cells), $contribution->scroll);

        return RecordOutcome::Recorded;
    }
}
