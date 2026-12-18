# Twig

| Name | Kind | Gives |
|---|---|---|
| `geo_distance(from, to)` | function | The `Distance` between two `Coordinates`; `null` when either is missing |
| `format_distance(locale = null, system = 'metric')` | filter | `850 m`, `12,3 km` in `fr_CA`; `7.7 mi` with `imperial`; empty for `null` |
| `geo_attributes(position, decimals = 7)` | function, safe HTML | The attributes of a place the `distance-sort` controller sorts: its target and its position, to that many decimals |
| `geo_blur(meters)` | filter | The middle of the cell of phil/geo's `CellGrid`, cells `meters` wide, the position falls in; `null` for `null` |
| `geo_visitor_country()` | function | The ISO 3166-1 alpha-2 code of the visitor's country, `CA`; `null` without an IP locator or for an unknown address |

```twig
{{ geo_distance(here, store.position)|format_distance }}
<li {{ geo_attributes(store.position, 3) }}>{{ store.name }}</li>
```

Without a locale, `format_distance` uses the current locale of Symfony's `LocaleSwitcher` — the request's, or the one `runWithLocale()` sets —, and PHP's default locale only when the application turns the translator off. A sub-request in another
language leaves PHP's default locale behind it; the switcher is back to the page's locale, so the rest of the page
keeps its digits.

`format_distance` builds one number formatter per locale and keeps those of 64 locales at most, so that locales taken
from requests cannot grow the memory of a worker that lives across requests.

## Blurring and the visitor's country

`geo_blur` publishes a position as the middle of its cell, the same for every position of the cell, so that pages read
again and again never narrow it down: `{{ geo_attributes(member.position|geo_blur(1000)) }}`. Rounding decimals, as
`geo_attributes(position, 2)` does, makes cells too, but narrower near the poles.

`geo_visitor_country()` reads the `VisitorCountry` service, registered when `ip_locator` names a MaxMind database or an
ipstack key. See [Geocoding](geocoding.md#the-visitors-country).

## schema.org

| Function | Gives |
|---|---|
| `geo_schema(coordinates)` | The coordinates as schema.org `GeoCoordinates`, or `null` |

The data composes into a JSON-LD document printed by the template:

```twig
<script type="application/ld+json">{{ data|json_encode(constant('JSON_UNESCAPED_SLASHES') b-or constant('JSON_UNESCAPED_UNICODE') b-or constant('JSON_HEX_TAG'))|raw }}</script>
```

`JSON_HEX_TAG` writes `<` and `>` as escapes, so no value can close the script element.
