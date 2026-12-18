# Privacy

Three tools publish or search positions without giving an exact one away. All are plain PHP and keep no state.

## Blurring by cell

`Privacy\CellGrid` lays a fixed grid over the Earth, cells about as many meters high and wide as its side (10 m to
1,000 km). `blur()` gives the middle of the cell a position falls in: every position of the cell gives the same middle.

```php
use Phil\Geo\Distance;
use Phil\Geo\Privacy\CellGrid;

$grid = CellGrid::of(Distance::kilometers(1));
$shown = $grid->blur($member->position);   // the same for every member of that square kilometer
$cell = $grid->cellOf($member->position);  // Cell: row, column, key() "5065:-5740"
[$southWest, $northEast] = $grid->bounds($cell);
```

The grid is fixed on purpose. Random noise added to each answer averages out over repeated requests and gives the
position back; a fixed cell gives the same answer every time. `Coordinates::blurred()`, which rounds decimals, makes
cells too, but their width in meters shrinks toward the poles; a `CellGrid` cell keeps its size up to about 89.4°.

A cell alone does not hide a person who is the only one in it: count the positions per cell and show a cell only past
a minimum, as phil/map-bundle's neighbourhood layer does.

## Privacy zones

`Privacy\PrivacyZone` is a circle, 100 m to 50 km wide, around a place to hide, a home most often. `hides()` tells
whether a position is inside, edge included; an application serves no position that is.

```php
use Phil\Geo\Privacy\PrivacyZone;
use Phil\Geo\Privacy\PrivacyZones;

$zone = PrivacyZone::around($home, Distance::meters(400), $secret);
// Store $zone->center and $zone->radius, not $home.
$zones = PrivacyZones::of($zone, ...$others);
$served = iterator_to_array($zones->visible($track), false);
```

A circle centred on the home gives the home away: the positions of a run stop on the circle, and its middle is easy to
find. `around()` moves the middle by up to half the radius, on a bearing and by a length drawn from an HMAC-SHA-256 of
the place, under a key derived from the secret by HKDF with the label `phil_geo.privacy_zone`. The same place and secret
always give the same zone, so the zone can be computed again; the place stays at least half a radius inside it. The
secret is the application's own, at least 16 bytes, and never shown; `#[SensitiveParameter]` keeps it out of stack
traces.

`PrivacyZone::of()` rebuilds a stored zone from its middle and radius. `PrivacyZones` holds up to 1,000 zones; `none()`
holds none.

## Filtering by radius

`Radius::around($center, $distance)` keeps the places within a distance of a point, nearest first, places at the same
distance in their order. The distance is at most half the Earth's circumference, `Radius::MAX_METERS`.

```php
use Phil\Geo\Radius;

$radius = Radius::around($venue, Distance::kilometers(25));
$box = $radius->box;   // BoundingBox: narrow a database query on indexed columns first
$near = $radius->filter($candidates, static fn (Store $store): Coordinates => $store->position);
$radius->contains($point);   // on the circle included
```

The bounding box rules most places out before any distance is computed. When the center is the visitor's position,
prefer sorting and filtering in the browser, with phil/geo-bundle's `distance-sort` controller and its `radius` value:
the position then never reaches the server.

## Moving a point

`Coordinates::moved($bearing, $distance)` gives the point reached by going a distance on a bearing, in degrees
clockwise from north, along a great circle. It crosses the antimeridian and the poles.
