# Extension points

The package is at `0.x`: its extension points are stable only from its 1.0 release. Until then, a minor version may
change them, and its CHANGELOG says how.

| To | Do |
|---|---|
| Keep the counts in a database | Implement `HeatmapStore`: one row per key and cell, and per key and scroll band, each with its count; `add()` writes one page view at once |
| Bound the beacon otherwise | Give `ContributionJson` another `maxBytes` and `maxClicks` |
| Map finer or coarser | Give `HeatmapPlan` another `finestLevel`, from 1 to 8 |
| Gather counts by week | Give `HeatmapPlan` the `PeriodGranularity::IsoWeek` granularity |
| Draw a map otherwise | Read the `ClickHeatmap` and `ScrollHeatmap` of `HeatmapReader`: their cells and steps are safe to show as they are |
