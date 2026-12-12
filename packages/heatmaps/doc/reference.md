# Reference

Every public type of the package, with its role.

| Type | Role |
|---|---|
| `Contribution` | What one page view sends: its path, its clicks and its scroll depth. |
| `ContributionJson` | Reads the beacon of a page view, within its limits. |
| `ContributionRecorder` | Turns a contribution into counts, one per cell and per page view. |
| `RecordOutcome` | Recorded, opted out, under no declared route, or nothing to record. |
| `HeatmapPlan` | The declared routes, the finest level, the period, the threshold and the excluded areas of a site. |
| `SmallNumberThreshold` | The number of page views under which no count is shown on its own, at least 2. |
| `DeviceClass` | Desktop, tablet or mobile. |
| `Point` | Where a click landed, as two fractions of the page. |
| `ExcludedArea` | A part of a page where no click counts. |
| `ScrollBand` | How far down a page view read, in bands of 5 %. |
| `Grid\GridCell` | A square of the hierarchical grid, from the whole page down to level 8. |
| `Period\HeatmapPeriod` | The ISO week or the month, in UTC, a contribution is counted in. |
| `Period\PeriodGranularity` | ISO week or month. |
| `Store\HeatmapKey` | The map a count belongs to: site, route, device class and period. |
| `Store\HeatmapStore` | Where the counts are kept. |
| `Store\InMemoryHeatmapStore` | Counts kept for the length of a process. |
| `Reading\HeatmapReader` | Reads a click map or a scroll map under the small-number threshold. |
| `Reading\ClickHeatmap` | The cells of a click map that may be shown, or a withheld map. |
| `Reading\ShownCell` | A shown cell and the page views that reached it. |
| `Reading\ScrollHeatmap` | The steps of a scroll map that may be shown, or a withheld map. |
| `Reading\ScrollStep` | A depth and the page views that read at least that far. |
| `Rendering\SvgHeatmapRenderer` | Draws a click map as an SVG to lay over a capture of the page. |
| `Exception\HeatmapsException` | Every exception of the library. |
| `Exception\InvalidContribution` | A beacon that is no contribution, or goes past a limit. |
| `Exception\InvalidHeatmapValue` | A setting or a stored value the library cannot work with. |
