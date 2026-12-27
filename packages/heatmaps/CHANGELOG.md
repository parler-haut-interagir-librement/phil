# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/heatmaps` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Changed

- The documentation no longer says that one visitor cannot reach the threshold alone: it counts page views, and a visitor
  who loads the page again counts again. Choose a higher threshold where a few visitors come back often.

## 0.1.2-alpha - 2026-12-26

### Security

- Refuses `phil/analytics-bundle` before 0.4.1-alpha when installed, its latest security release; earlier versions are no
  longer accepted.

## 0.1.1-alpha - 2026-12-16

### Security

- Requires `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620`
  and `CVE-2026-149621`.

## 0.1.0-alpha - 2026-12-15

### Added

- `ContributionJson` and `Contribution`: the beacon of a page view, its path, its clicks as fractions of the page and
  its scroll depth; any other field refused, within 16 KiB, 100 clicks and a path of 2048 bytes.
- `HeatmapPlan`: the declared routes, as a `RouteCollection` of `symfony/routing`, the small-number threshold, the
  finest grid level, the period and the excluded areas of each route.
- `SmallNumberThreshold` and `DeviceClass`: at least 2 page views per shown count; desktop, tablet or mobile.
- `ContributionRecorder` and `RecordOutcome`: nothing counted under Do Not Track or Global Privacy Control, nor under
  a path that matches no declared route; a click in an excluded area dropped; one count per cell and per page view at
  every level.
- `Point`, `ExcludedArea` and `ScrollBand`: fractions of the page, areas where no click counts, depths in bands of 5 %.
- `Grid\GridCell`: the hierarchical grid, from the whole page down to 256 × 256 cells.
- `Period\HeatmapPeriod` and `Period\PeriodGranularity`: ISO weeks or months, in UTC, fixed at ingestion.
- `Store\HeatmapKey`, `Store\HeatmapStore` and `Store\InMemoryHeatmapStore`: counts by site, route, device class and
  period, and their retention by period.
- `Reading\HeatmapReader`, with `ClickHeatmap`, `ShownCell`, `ScrollHeatmap` and `ScrollStep`: maps read under the
  small-number threshold, cells merged into a larger one and scroll bands grouped until they meet it, a map under it
  withheld.
- `Rendering\SvgHeatmapRenderer`: an SVG to lay over a capture of the page, in `currentColor`.
- The fuzz target `heatmaps-contribution-json`.
- The documentation in `doc/`, one file per topic, indexed by the README, `doc/usage.md` among them.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
