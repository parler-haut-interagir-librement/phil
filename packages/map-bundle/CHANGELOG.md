# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/map-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.2-alpha.

### Changed

- The development requirements take `phil/reservation-bundle` 0.3, its latest security release, and no earlier one.
- Refuses `phil/reservation-bundle` before 0.3, its latest security release, when installed.

## 0.4.1-alpha - 2026-12-29

### Security

- Refuses `phil/reservation-bundle` before 0.2 when installed: on MySQL and MariaDB, the reservations of `Ann` were
  found for the holder `ann`. Run its migration on MySQL and MariaDB.

## 0.4.0-alpha - 2026-12-26

### Changed

- **Break.** The bundle requires `phil/ux-kit-bundle` 0.11, whose bundle is to be registered, and names the recipes with
  its `phil_ux_kit()`. The option `phil_map.kit_subdirectory`, the class `KitComponents` and
  `phil_map_kit()` are gone: write `phil_ux_kit.components.subdirectory` in place of the option, and
  `phil_ux_kit()` in place of `phil_map_kit()` in a template that replaces one of the bundle.
- The recipes the templates call are declared in `composer.json`: the kit logs those the application has not installed,
  with the commands that install them.

### Fixed

- The browser test serves `lib/legend.js`, which the controller imports since 0.3.0-alpha: its page did not start.

## 0.3.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/ux-kit-bundle` 0.10, the minor version released with it, and no earlier one.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Added

- A search above each list of more than one line, hidden until the controller connects: it hides the lines, and the
  markers, that do not hold every word typed, accents and case ignored, and its status says how many are shown.
  `MapView` takes its label and its status as its last, optional arguments, `searchLabel` and `shownLabel`.
- Markers close on the screen grouped into one that says how many places it holds and zooms on them when chosen, made
  again at each zoom (`Maps::CLUSTER_PIXELS`, under the map's `extra.phil.cluster`).
- `Maps::places()` and `Maps::neighbourhood()` take phil/geo's `PrivacyZones` as their last argument, `zones`: a place
  inside a zone is neither a marker nor a line, a position inside one is not counted.
- The messages `legend.search`, `legend.shown` and `cluster.places`, in English and in French.
- A functional test of the page as a browser without JavaScript gets it: the lists whole, the search hidden, no
  member's position in the neighbourhood.

### Changed

- `PrivacyGrid` computes its cells with phil/geo's `CellGrid`, which needs the next version of phil/geo.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.
- Requires `phil/geo` 0.2, the minor version released with it, and no earlier one.

### Fixed

- A cell of the privacy grid that starts at the antimeridian has its west corner at -179.9999999 instead of -180, which
  `Coordinates` turned into 180: its rectangle no longer spans the whole Earth.

## 0.2.4-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/ux-kit` 0.9, the minor version published on 2026-12-11, and no earlier one.

### Security

- Requires `symfony/http-foundation` and `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`.

## 0.2.3-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-leaflet-map`, `symfony/ux-map`,
  `symfony/ux-twig-component`), for its hardening of the requests the components answer; earlier versions are no longer
  accepted.

## 0.2.2-alpha - 2026-12-08

### Security

- Requires `phil/geo` 0.1.2-alpha, whose messages no longer name the IP address looked up; earlier versions are no
  longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-01

### Security

- Requires `phil/geo` 0.1.1-alpha, which puts a timeout on its HTTP adapters and no longer sends a private address to
  ipstack; earlier versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-11-29

### Added

- `tiles.proxy.http_client`, the HTTP client the tile proxy fetches with, and `tiles.proxy.path`, a template relative to
  that client's base address, read by `TilePath`: a scoped client with `retry_failed.base_uris` then asks the mirrors of
  the tile server in turn. The address that answers is read by `phil/url` before the tile is read; `tiles.url` stays the
  template of direct tiles.
- The fuzz target `map-bundle-tile-paths`.

## 0.1.1-alpha - 2026-11-25

### Changed

- The development requirements accept `phil/ux-kit` 0.6, the minor version of its main branch and no earlier one, so
  that the package installs on its own beside that package.
- Requires the latest minor of each dependency (`twig/twig` 3.31, `symfony/cache-contracts` 3.8,
  `symfony/http-client-contracts` 3.8, `symfony/translation-contracts` 3.8, …), and of each development requirement
  (`symfony/ux-twig-component` 3.8, `symfony/stimulus-bundle` 3.8).

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.0-alpha - 2026-11-20

### Added

- Maps on Symfony UX Map and its Leaflet bridge, decorated through their events by a Stimulus controller served by
  AssetMapper, with a stylesheet on the tokens of PHIL UX.
- `TileSource`: the tile template read by `phil/url`, its attribution and its grid.
- The tile proxy, the default: tiles fetched by the site under its own user agent, kept in a cache pool, bounded in size
  and time, never forwarding anything of the visitor; failures answered 502 and not kept.
- Direct tiles without referrer and, by default, without cookies; no tiles at all.
- `PmtilesLayer`: a self-hosted PMTiles archive, raster or vector, read by `pmtiles` or `protomaps-leaflet` from the
  import map, falling back on the proxied tiles when the package is missing.
- `MapPlace` and `SiteAddress`: places from `phil/geo` as markers, their texts escaped.
- `PrivacyGrid` and `Neighbourhood`: positions counted by cell of a fixed grid, only the cells that hold the minimum
  shown, never a position.
- `FloorPlan` and `Booth`: plans on Leaflet's flat reference system, as an image or as tiles, their booths in the classes
  of their states.
- `BoothAvailability`, with `ReservationBoothAvailability` on `phil/reservation-bundle`, put in place when it is a
  service, and `UnknownBoothAvailability`.
- `ImageTiler`, `GdImageTiler` and `phil:map:tile-image`: large images cut into tiles with GD, their size checked before
  their pixels.
- `Maps`, `MapView` and `phil_map()`: every map with the list of what it shows, drawn with the Item recipe of the PHIL UX
  kit, visible without JavaScript; the words in English and French.
- The Flex recipe in `recipe/0.1`: the bundle, the proxied tiles and the proxy's route.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
