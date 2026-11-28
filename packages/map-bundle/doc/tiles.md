# Tiles

A geographic map draws on tiles, images of 256 pixels fetched by the browser for each zoom and position. Whoever serves
them sees which part of the world the visitor looks at. `tiles.source` decides who that is.

| Source | The browser asks | The tile server sees |
|---|---|---|
| `proxy` (default) | the site | the site, under its user agent; never the visitor's address, cookies or referrer |
| `direct` | the tile server | the visitor's address; no referrer, and no cookies when `anonymous` is on |
| `pmtiles` | the site, for byte ranges of one archive | nobody: there is no tile server |
| `none` | nothing | nobody: the markers and shapes alone |

## The proxy

`ProxiedTiles` points Leaflet at the route `phil_map_tile`, `/_map/tiles/{z}/{x}/{y}` with the recipe's prefix. The
controller fetches the tile from the template of `tiles.url` with Symfony's HTTP client and keeps it in the cache pool
of `tiles.proxy.cache` for `tiles.proxy.ttl` seconds; browsers may keep it as long.

It fetches only what the source's grid holds — at zoom z, x and y from 0 to 2^z − 1, and z up to `tiles.max_zoom`;
anything else is answered 404 without a request. The source has `tiles.proxy.timeout` seconds; its answer is an image
— PNG, JPEG or WebP — of `tiles.proxy.max_bytes` at most, checked while it downloads, without redirects. Anything else
is answered 502 and not kept, so that the next request asks again. The proxy sends its own user agent and `Accept`
header and nothing of the visitor's request.

The default template is OpenStreetMap's standard tiles. Their usage policy asks for a user agent that names the site,
for caching, and forbids heavy traffic: they suit development and light use. A site with real traffic names a tile
provider it has an agreement with, or serves a PMTiles archive.

```yaml
phil_map:
    tiles:
        url: 'https://tiles.example.org/{z}/{x}/{y}.png'
        attribution: '© Example tiles, © OpenStreetMap contributors'
        proxy:
            user_agent: 'example.org maps (maps@example.org)'
            cache: cache.tiles
```

## Mirrors of the tile server

A tile server of one's own, or a provider's, often runs on several hosts. A scoped client of Symfony's HTTP client
names them: `base_uri` is the first one asked, and `retry_failed.base_uris` lists the others, tried in turn, one per
retry, when a request fails. The proxy takes that client as `tiles.proxy.http_client`, and asks it for
`tiles.proxy.path`, a template that is a path rather than an address:

```yaml
framework:
    http_client:
        scoped_clients:
            tiles.client:
                base_uri: 'https://tiles-a.example.org'
                retry_failed:
                    max_retries: 2
                    delay: 200
                    base_uris: ['https://tiles-b.example.org', 'https://tiles-c.example.org']

phil_map:
    tiles:
        source: proxy
        url: 'https://tiles-a.example.org/osm/{z}/{x}/{y}.png'   # the template of direct tiles, and the grid's source
        attribution: '© Example tiles, © OpenStreetMap contributors'
        proxy:
            http_client: tiles.client
            path: '/osm/{z}/{x}/{y}.png'                         # a path: the client puts each host in front of it
            user_agent: 'example.org maps (maps@example.org)'
```

The client resolves the path against the host of each attempt, as RFC 3986 says:
`https://tiles-a.example.org/osm/3/4/2.png`, then `https://tiles-b.example.org/osm/3/4/2.png`. A path without a leading
slash goes after the base address's path up to its last slash: `tiles/{z}/{x}/{y}.png` under
`https://tiles.example.org/v2/` asks for `https://tiles.example.org/v2/tiles/3/4/2.png`. Without `tiles.proxy.path`, the
proxy asks for the address of `tiles.url`, which keeps its host on every retry, so that a mirror is never asked.

`tiles.url` stays the template Leaflet gets when `tiles.source` is `direct`, and `tiles.max_zoom` the grid the proxy
answers 404 outside of; the path serves the proxy alone and never reaches the browser. The cache keeps the tiles under
the path.

The path is read by `TilePath` when the container compiles: it has `{z}`, `{x}` and `{y}`, no scheme, no `//` at its
start that would name a host, no backslash, no fragment, no `.` nor `..` segment, written plainly or escaped, and only
the characters a path and a query may hold, ASCII without spaces. Whichever host answers, its address is read by
`phil/url` before the tile is read, as the address of `tiles.url` is: an IP address, a host without a dot, or
`localhost` unless `tiles.allow_localhost` is on, gives no tile, answered 502 and not kept. A user name and a password
in a base address are the client's own: Symfony's HTTP client sends them as an `Authorization` header to that host only.

Each attempt has the proxy's `timeout`: one tile may hold a worker for `max_retries + 1` times `tiles.proxy.timeout`,
plus the delays between the attempts. The proxy follows no redirect, on any host. With `tiles.proxy.path` set and a
client without a base address, every tile is answered 502.

## Direct tiles

`DirectTiles` gives Leaflet the template itself, with `referrerPolicy: no-referrer` and, unless `tiles.anonymous` is
off, `crossOrigin: anonymous`: the browser sends no cookies, and the tile server must answer with CORS headers.

## PMTiles archives

A PMTiles archive holds every tile of a region in one file, read by range requests: the site serves it as any static
file, and no tile server exists. `PmtilesLayer` is the bundle's adapter for it:

```yaml
phil_map:
    tiles:
        source: pmtiles
        pmtiles:
            url: /maps/region.pmtiles
            kind: vector        # raster: images; vector: vector tiles drawn in the browser
            attribution: '© OpenStreetMap contributors'
            max_zoom: 15
            flavor: light
```

The archive is read in the browser by the `pmtiles` package for a raster archive and by `protomaps-leaflet` for a vector
one; both are optional, added to the import map by the application:

```sh
php bin/console importmap:require pmtiles
php bin/console importmap:require protomaps-leaflet
```

When AssetMapper's import map lacks the package, `PmtilesLayer` says so in the log and the map uses the proxied tiles.
In the browser, the controller takes the proxied tiles away before the map is made and gives them back only if the
package fails to load.

## A base layer of the application's

Another source is a `BaseLayer`; alias it:

```yaml
services:
    Phil\MapBundle\Application\Contract\BaseLayer: '@App\Maps\SatelliteTiles'
```
