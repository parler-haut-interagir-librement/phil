<?php

declare(strict_types=1);

namespace Phil\Heatmaps\Store;

use Phil\Heatmaps\Period\HeatmapPeriod;
use Phil\Heatmaps\ScrollBand;

/**
 * Counts kept in memory, for tests and for a process that reads what it counted.
 */
final class InMemoryHeatmapStore implements HeatmapStore
{
    /** @var array<string, HeatmapKey> */
    private array $keys = [];

    /** @var array<string, array<string, int>> */
    private array $cells = [];

    /** @var array<string, array<int, int>> */
    private array $scrolls = [];

    public function add(HeatmapKey $key, array $cells, ?ScrollBand $scroll): void
    {
        $id = $key->toString();
        $this->keys[$id] = $key;

        foreach ($cells as $cell) {
            $this->cells[$id][$cell->toString()] = ($this->cells[$id][$cell->toString()] ?? 0) + 1;
        }

        if ($scroll instanceof ScrollBand) {
            $this->scrolls[$id][$scroll->index] = ($this->scrolls[$id][$scroll->index] ?? 0) + 1;
        }
    }

    public function cellCounts(HeatmapKey $key): array
    {
        return $this->cells[$key->toString()] ?? [];
    }

    public function scrollCounts(HeatmapKey $key): array
    {
        return $this->scrolls[$key->toString()] ?? [];
    }

    public function forgetBefore(string $site, HeatmapPeriod $period): void
    {
        foreach ($this->keys as $id => $key) {
            if ($key->site === $site && $key->period->isBefore($period)) {
                unset($this->keys[$id], $this->cells[$id], $this->scrolls[$id]);
            }
        }
    }
}
