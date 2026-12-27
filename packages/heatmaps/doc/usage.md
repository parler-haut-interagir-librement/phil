# Usage

## The beacon

When a page view ends — at `pagehide`, with `navigator.sendBeacon()` — the page sends one JSON object:

```json
{"path": "/shop/tea", "clicks": [[0.5, 0.25], [0.12, 0.9]], "scroll": 0.8}
```

- `path` is the path of the page; the query string and the fragment are dropped when it is matched.
- `clicks` lists where the page was clicked, each `[x, y]` as fractions of the layout width and of the document
  height, from 0 to 1. It is optional.
- `scroll` is the deepest point read, as a fraction of the document height. It is optional.

`ContributionJson` refuses any other field, a document over 16 KiB or over 100 clicks, a path over 2048 bytes and any
value outside the page, with `InvalidContribution`: nothing of a refused beacon is counted. The device class does not
come from the beacon but from the `User-Agent`, read on the server, for instance by `phil/analytics-bundle`.

## The plan

```php
use Phil\Heatmaps\{ExcludedArea, HeatmapPlan, Point, SmallNumberThreshold};
use Phil\Heatmaps\Period\PeriodGranularity;
use Symfony\Component\Routing\{Route, RouteCollection};

$routes = new RouteCollection();
$routes->add('home', new Route('/'));
$routes->add('product', new Route('/shop/{slug}'));

$plan = new HeatmapPlan(
    $routes,
    SmallNumberThreshold::of(10),
    finestLevel: 5,
    granularity: PeriodGranularity::Month,
    excludedAreas: ['product' => [ExcludedArea::between(Point::of(0, 0.8), Point::of(1, 1))]],
);
```

- **Only a declared route is mapped**, under its name, matched as a GET by the `UrlMatcher` of `symfony/routing`. A
  path that matches none counts nothing: a forged path creates no map, and a placeholder such as a user name is never
  kept. The query string and the fragment are dropped before matching.
- The threshold is at least 2: a count of one page view would designate its visitor.
- The finest level, from 1 to 8, bounds the grid: level 5 has 32 × 32 cells.
- The period is an ISO week or a month, in UTC. A site keeps one granularity: reading a week beside the days or the
  overlapping weeks it is made of would give away, by difference, the small counts each one hides.
- An excluded area, edges included, drops every click in it: a form, an account menu, any area whose clicks would tell
  what a visitor typed or who they are.

## The recorder

```php
use Phil\Heatmaps\ContributionRecorder;

$outcome = new ContributionRecorder($store, $clock)->record('shop', $plan, $contribution, $device, $optedOut);
```

`record()` returns a `RecordOutcome`:

| Outcome | When |
|---|---|
| `OptedOut` | `$optedOut` is true: the browser sends `DNT: 1` or `Sec-GPC: 1`; nothing of the contribution is read. |
| `UndeclaredRoute` | The path matches no declared route. |
| `NothingToRecord` | Every click is in an excluded area, and no depth was sent. |
| `Recorded` | The contribution counted. |

A recorded page view adds one to each cell its clicks reached, **once per cell**, at every level from the whole page
down to the finest, and one to the band of its scroll depth. Many clicks of one page view on one cell count once.

The threshold counts page views, not people. A visitor who loads the page again counts again, and may reach it alone: the
package keeps nothing that would tell the two visits are one person's. Where a few visitors come back often, on an
internal site or a page behind a login, choose a higher threshold.

## The grid

`GridCell` is a square of the page. Level 0 is the whole page, and each level splits every cell of the one above into
four: level `n` has 2ⁿ columns and 2ⁿ rows. A cell is written `level/column/row`, such as `3/5/2`; `GridCell::containing()`
gives the cell of a level a point falls in.

## The reader

```php
use Phil\Heatmaps\Reading\HeatmapReader;
use Phil\Heatmaps\Store\HeatmapKey;

$key = new HeatmapKey('shop', 'product', DeviceClass::Mobile, HeatmapPeriod::fromString('2026-12'));
$reader = new HeatmapReader($store);
$clicks = $reader->clicks($key, $plan);
$scroll = $reader->scroll($key, $plan);
```

The small-number threshold applies when a map is read; the store keeps every count whole.

- **Clicks.** A cell is split into its four children only when every child some page view reached meets the
  threshold; otherwise it is shown whole. Shown cells never overlap, so no parent minus its children gives away a small
  count. A map whose whole page is under the threshold is withheld: `isWithheld()` is true and it has no cell.
- **Scroll.** The bands are grouped from the bottom of the page up until each group meets the threshold. Each
  `ScrollStep` says how many page views read at least that far; the first is at 0 % with every page view. Between two
  steps, at least the threshold of page views stopped.

## The renderer

```php
use Phil\Heatmaps\Rendering\SvgHeatmapRenderer;

$svg = new SvgHeatmapRenderer()->render($clicks, 'Clicks on the product page, mobile, December 2026');
```

The SVG stretches to the box it is given, to lay over a capture of the page at the width of the device class. Each
shown cell is a square in `currentColor`, more opaque the more page views reached it, with its count in
`data-page-views` and in a `<title>`. The title of the map is escaped.

## Retention

`HeatmapStore::forgetBefore($site, $period)` forgets the counts of a site for every period that starts before the
given one. Run it on a schedule, with the retention the site declares.
