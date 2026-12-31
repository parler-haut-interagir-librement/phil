# Astronomy and calendars

The sky is computed, never read from a table, by the algorithms of Jean Meeus, *Astronomical Algorithms*, 2nd edition
(Willmann-Bell, 1998). Every instant is in UTC.

| Type | Method | Range | Accuracy |
|---|---|---|---|
| `Seasons::of(year, Season)` | Chapter 27: the mean instant of table 27.B, the 24 periodic terms of table 27.C | 1000–3000 | Within a minute over the 21st century |
| `MoonPhases::between(from, until, phases)`, `jde(k, phase)` | Chapter 49: the mean phase, its periodic terms and the 14 planetary arguments | 1000–3000 | A few seconds |
| `Sun::longitude(jde)`, `declination(jde)`, `rightAscension(jde)` | Chapter 25, low accuracy | any | 0.01° |
| `Sun::equationOfTime(jde)` | Chapter 28, Smart's formula 28.3 | any | A few seconds |
| `SunTimes::on(place, day)` | The transit and the hour angle of each altitude, read again four times | 1000–3000 | A minute between the polar circles |
| `Sun::distance(jde)`, `obliquity(jde)`, `nutation(jde)` | Chapters 25 and 22 | any | 0.0001 au; a few seconds of arc |
| `Moon::position(jde)` | Chapter 47, every term of tables 47.A and 47.B | any | 10″ in longitude, 4″ in latitude |
| `Eclipses::solar(from, until)`, `lunar(from, until)`, `solarAt(k)`, `lunarAt(k)` | Chapter 54 | 1000–3000 | Two minutes; γ within 0.005 |
| `EclipseViews::of(eclipse, ...places)` | The Sun and the Moon in the sky of a place: chapters 11, 12, 13, 25 and 47 | 1000–3000 | A minute; magnitude within 0.01 |

The algorithms give Terrestrial Time; `JulianDay` takes ΔT off with the polynomials of Espenak and Meeus from 1900 to
2150 — 75 s for mid-2026, where 69 s are observed — and their long-term parabola outside: about 35 minutes in 1000
and 74 in 3000. ΔT is not known that far from today: an instant there may be some minutes off, still far less than a
day.

## Sunrise, sunset and twilights

A `Place` is a latitude, north positive, a longitude, east positive, in decimal degrees, and the time zone its times
are read in; a coordinate out of its range is an `InvalidPlace`. `SunTimes::on($place, $day)` gives the `SolarDay` of
the date `$day` falls on in that time zone:

| Member | Gives |
|---|---|
| `noon` | The solar noon, the Sun's transit |
| `sunrise()`, `sunset()` | When the Sun's upper limb crosses a sea horizon; null under the midnight sun or in the polar night |
| `dawn(Twilight)`, `dusk(Twilight)` | When a twilight begins and ends — civil by default, nautical, astronomical: the Sun's centre 6°, 12° or 18° below the horizon |
| `sun`, `twilight(Twilight)` | The `Crossing` of each altitude: `morning`, `evening`, and `Altitude` — `Crosses`, `AlwaysAbove`, `AlwaysBelow` |
| `dayLength()` | The seconds from sunrise to sunset: 86 400 under the midnight sun, 0 in the polar night |

The transit is mean noon at the place's longitude, corrected by the equation of time. Each crossing starts from it:
the hour angle at which the Sun's centre reaches the altitude, for the Sun's declination there, gives a first instant,
where the declination and the equation of time are read again, four times. Sunrise and sunset take the Sun's
centre 0.8333° below the horizon — 34′ of refraction and 16′ of the Sun's half-diameter —, as published tables do;
the place's height and the terrain around it are not counted.

A crossing belongs to the solar day around the date's noon: in Reykjavík in June, the sunset after midnight is the
evening's, on the next date. The times are within a minute of the published ones between the polar circles; near the
days where the Sun only grazes an altitude, a few minutes.

```php
use Phil\Almanac\Astronomy\SunTimes;
use Phil\Almanac\Astronomy\Twilight;
use Phil\Almanac\Place;

$zone = new DateTimeZone('America/Toronto');
$day = SunTimes::on(new Place(45.5017, -73.5673, $zone), new DateTimeImmutable('2026-06-20', $zone));

$day->sunrise()?->format('H:i');               // 05:05
$day->sunset()?->format('H:i');                // 20:46
$day->dawn(Twilight::Nautical)?->format('H:i'); // 03:36
```

## Eclipses

`Eclipses::solar($from, $until)` and `Eclipses::lunar($from, $until)` give the eclipses whose greatest falls in a
period, its end excluded, in order. Each new or full moon near a node of the Moon's orbit is corrected to the instant
of the greatest eclipse; its `gamma`, the least distance of the shadow's axis from the Earth's centre in Earth radii,
and the radius `u` of the umbra tell whether there is an eclipse and of which kind.

| Type | Members |
|---|---|
| `SolarEclipse` | `at`; `kind`, a `SolarEclipseKind` — `Total`, `Annular`, `Hybrid`, `Partial` —; `central`; `gamma`; `magnitude`, for a partial eclipse only |
| `LunarEclipse` | `at`; `kind`, a `LunarEclipseKind` — `Total`, `Partial`, `Penumbral` —; `gamma`; `penumbralMagnitude`, `umbralMagnitude`; the spans `penumbral`, `partial` and `total`, each a start and an end, null for a phase the eclipse does not have |

Compared with every eclipse of
[NASA's catalogs](https://eclipse.gsfc.nasa.gov/eclipse.html) from 1001 to 2999, some 4,800 of each body, the greatest
is within two minutes and the magnitudes of the Moon's within 0.01. Only an eclipse at the very limit of being one can
differ: of each body, one is missing over these twenty centuries — the Sun's of 1935 January 5, whose magnitude is
0.0013, and the Moon's of 2791 February 11, 0.0006 —, and three of the Moon's are given that the catalog does not have,
in 1579, 1600 and 1864, of a magnitude under 0.004. From 2001 to 2100, the 224 eclipses of the Sun and the 228 of the
Moon are all there. The kind differs, likewise, for some eclipses at the edge of two kinds: 2015 April 4 is
partial here, and total by 0.0008 of the Moon's diameter there.

The series of chapter 54 gives one `gamma` for both bodies. It is a solar eclipse's: for a lunar one, whose shadow is
met at the Moon and not on the Earth, `gamma` is taken 1/389 smaller, the ratio of the distances of the Moon and the
Sun. It is within 0.005 of the catalog's then, instead of 0.008. Without it, eleven more eclipses of the Moon by the
edge of the penumbra are missed, that of 2027 July 18 among them.

### Where an eclipse is seen from

`EclipseViews::of($eclipse, ...$places)` tells what a `Place` sees of an eclipse, an `EclipseView`, or null when it is
not visible there. Of several places, a region, it gives the view of the one that sees it best: null when none does.

| Member | Gives |
|---|---|
| `kind` | What the place sees: `Total`, `Annular` or `Partial` for the Sun, `Total`, `Partial` or `Penumbral` for the Moon. A total eclipse of the Sun is `Partial` from most places that see it; `Hybrid` is never a place's |
| `at` | The greatest eclipse of the place, in its time zone; when the Sun or the Moon is down then, the nearest moment it is up, at its rising or setting |
| `magnitude` | For the Sun, the fraction of its diameter covered at `at`; the Moon's diameter over the Sun's when total or annular. Null for the Moon |
| `place` | The place |

```php
use Phil\Almanac\Astronomy\Eclipses;
use Phil\Almanac\Astronomy\EclipseViews;
use Phil\Almanac\Place;

$zone = new DateTimeZone('America/Toronto');
$montreal = new Place(45.5017, -73.5673, $zone);
[$eclipse] = Eclipses::solar(new DateTimeImmutable('2026-08-01', $zone), new DateTimeImmutable('2026-09-01', $zone));

$eclipse->kind;                                // SolarEclipseKind::Total, in Spain and Iceland
$view = EclipseViews::of($eclipse, $montreal);
$view?->kind;                                  // SolarEclipseKind::Partial
$view?->magnitude;                             // 0.29
```

The Sun and the Moon are placed in the sky of the place, seen from there and not from the Earth's centre, and up when
their upper limb is above a sea horizon, as for sunrise. Compared with the views computed from NASA's Besselian elements
for eleven eclipses of the Sun and 21 places of both hemispheres, the kind is the same every time, the greatest within a
minute, and the magnitude within 0.006, 0.008 at sunrise or sunset. Compared with the elements of its Lunar Eclipse
Explorer for the 228 eclipses of the Moon from 2001 to 2100 and eight places, the phase seen is the same but for eight
cases of 1,824, where the Moon rises or sets as the phase changes, or where the eclipse itself is at the limit of its
kind.

- **Near the edge of the path of a total or annular eclipse**, some kilometres either side, the kind is not certain.
- **Far from today**, ΔT is not known: by the year 1000 or 3000, a place may see what one some degrees west or east of
  it sees.
- **The terrain, the height of the place and the weather are not counted**: an eclipse at the horizon may be hidden.
- **An eclipse of the Moon by the penumbra** is counted as seen, though the eye hardly notices most of them:
  `penumbralMagnitude` tells the deeper ones.

A rule keeps the visible ones: `solar eclipse visible from 45.5017 -73.5673` ([rules.md](rules.md)).

## Easter

`Easter::western()` follows the Gregorian computus (the anonymous algorithm of Meeus's chapter 8);
`Easter::orthodox()` the Julian computus, written in the Gregorian calendar — 13 days later from 1900 to 2099. Both
cover 1583 to 4099 and give midnight in the time zone asked.

## The Chinese New Year

`ChineseNewYear::of()` follows the rules of China's calendar since 1645: days in China's time; the eleventh month
holds the December solstice; a year of thirteen months, from one eleventh month to the next, makes its first month
without a principal term — the Sun entering a sign — a leap month. The new year is two new moons after the eleventh
month's start, three when a leap eleventh or twelfth month falls between, as at the end of 2033.
`animal()` and `element()` follow the cycles of twelve and of ten: 2026 is the year of the fire horse. A year reads
the December solstice before it and the new moons after the next one: `of()` gives the years from 1001 to 2999,
`ChineseNewYear::FIRST_YEAR` to `LAST_YEAR`.

The range errors are `OutOfRange`.
