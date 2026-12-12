# phil/heatmaps

**Click and scroll heatmaps of declared pages, counted per page view without any identifier.**

phil/heatmaps is a plain PHP library.

A page view sends, once, where it was clicked and how far down it was read, as fractions of the page. The library
counts it under the declared route of the page, the device class and the period, once per cell of a hierarchical grid:
every count is a number of distinct page views, never of clicks, and nothing that could tell a visitor is kept — no
identifier, no element, no typed text, no instant. A browser that sends Do Not Track or Global Privacy Control counts
nothing, and a click in an area the site excludes, such as a form, is dropped.

A map is read under the small-number threshold the site chooses, the same as for its other aggregates. A cell that too few page views reached is
shown merged into a larger one, and a whole map under the threshold is withheld; the scroll depths are grouped the
same way. No shown number, nor any difference between two shown numbers, counts fewer page views than the threshold.

## Status

| Part | State |
|---|---|
| `ContributionJson`: the beacon of a page view, read within limits | Implemented |
| `HeatmapPlan`: declared routes, finest level, period, threshold and excluded areas | Implemented |
| `ContributionRecorder`: privacy signals, declared routes, one count per cell and per page view | Implemented |
| `GridCell`: the hierarchical grid, from the whole page down to 256 × 256 cells | Implemented |
| `HeatmapPeriod`: ISO weeks or months, in UTC | Implemented |
| `HeatmapStore` and `InMemoryHeatmapStore`, with retention by period | Implemented |
| `HeatmapReader`: click and scroll maps under the small-number threshold | Implemented |
| `SvgHeatmapRenderer`: an SVG to lay over a capture of the page | Implemented |
| A store over a database table | Planned |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Usage](doc/usage.md) | The beacon, the plan, the recorder, the grid, the periods, the reader and the renderer. |
| [Extension points](doc/extension-points.md) | What an application may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz target. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/heatmaps
```

```php
use Phil\Heatmaps\{ContributionJson, ContributionRecorder, DeviceClass};
use Phil\Heatmaps\Reading\HeatmapReader;

// When a page view ends and sends its beacon; $optedOut is true under `DNT: 1` or `Sec-GPC: 1`:
$recorder = new ContributionRecorder($store, $clock);
$recorder->record('shop', $plan, new ContributionJson()->decode($body), DeviceClass::Mobile, $optedOut);

// When the administration opens a map:
$map = new HeatmapReader($store)->clicks($key, $plan);
```

## Requirements

PHP 8.5 or later, `symfony/routing` for the declared routes, and a PSR-20 clock such as `symfony/clock`.
`phil/analytics-bundle` reads the device class and the privacy signals of a page view, and holds the threshold of the
site's other aggregates.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
