# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/geo-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- `DatabaseUpdater` writes the new checksum to a file of its own, checks it, then renames it over the old one, once
  the database has its place. It was written in place without a check: a full disk or a stop halfway left half a
  checksum. A database or a checksum that cannot be replaced is now said, by `UpdateFailed`.

## 0.3.1-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.3.0-alpha - 2026-12-18

### Added

- `Infrastructure\Http\VisitorCountry`, registered with an IP locator: the ISO 3166-1 alpha-2 code of the visitor's
  country, from `Request::getClientIp()`, kept on the request so that a page asks the locator once, null when the
  address is unknown or the locator fails; the address is kept nowhere. `geo_visitor_country()` gives it in Twig.
- `geo_blur(meters)`, a Twig filter: the middle of the cell of phil/geo's `CellGrid` the position falls in.
- The `radius` value of the `distance-sort` controller: the places farther than it, and those without a position, are
  hidden, in the browser, so that the visitor's position never reaches the server; `sorted` then carries
  `detail.shown`.
- The documentation of the visitor's country, of the blurring by cell and of the filter by radius, with phil/geo's
  `Radius` beside the Doctrine query, in English and in French.

### Changed

- `GeoExtension` takes the `VisitorCountry` service as its second, optional argument.
- Requires `phil/geo` 0.2, the minor version released with it, and no earlier one.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `symfony/form` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`.

## 0.2.0-alpha - 2026-12-11

### Added

- `ip_locator.maxmind.lock.ttl` and `DatabaseUpdater::LOCK_TTL`, the matching last argument of `DatabaseUpdater`: the
  seconds the lock of `phil:geo:maxmind:update` lives at most in a store whose locks expire, one hour by default, so
  that a host that dies holding it does not block the updates for good. The flock file of the default ignores it.

### Changed

- The lock of `phil:geo:maxmind:update` is set in one node, `ip_locator.maxmind.lock`, as in phil/backup-bundle:
  `ip_locator.maxmind.lock_factory` becomes `ip_locator.maxmind.lock.factory`; rename the key in your configuration.
- The alias of the `main` branch is `0.2.x-dev`, the minor version these changes open, so that the packages that
  require 0.2 install beside the main branch.

- `symfony/lock` is suggested, no longer required: only a MaxMind account, which downloads the database, needs it,
  and such an account without the package is refused with the `composer require` to run. An application that sets
  `ip_locator.maxmind.account_id` requires `symfony/lock` itself.

- The lock of an update is taken for `lock.ttl` seconds in place of none: with a store whose locks expire, such as
  Redis, the store's own lifetime, 300 seconds for Redis, no longer cuts short a slow download.
- The archive MaxMind sends is compared with its published checksum by `hash_equals()`, which the taint analysis asks
  for any digest: no secret is at stake, and the analysis no longer needs an exception for the file.

## 0.1.5-alpha - 2026-12-08

### Security

- Requires `phil/geo` 0.1.2-alpha, whose messages no longer name the IP address looked up; earlier versions are no
  longer accepted.

### Added

- `ip_locator.maxmind.lock_factory`, the service id of the Symfony Lock factory `phil:geo:maxmind:update` runs under,
  and the matching last argument of `DatabaseUpdater`: hosts that update one database on shared storage, where flock
  may not hold, name a factory whose store they share.

### Changed

- `DatabaseUpdater` takes its lock through `symfony/lock`, now required, named `DatabaseUpdater::LOCK_PREFIX` and the
  SHA-256 of the database's path. Without a factory, the lock is a flock file beside the database,
  `sf.phil_geo.maxmind-` and a hash, in place of `<database>.lock`, which can be deleted once no update of the
  previous version runs. A lock that cannot be taken fails the update with the reason.

## 0.1.4-alpha - 2026-12-02

### Changed

- `symfony/translation` is required, no longer suggested: its `LocaleSwitcher`, whose locale `format_distance` follows
  when given none, is always there to give the page its locale back after a sub-request. PHP's default locale serves
  only an application that turns the translator off.

### Fixed

- `format_distance` without a locale writes the digits of the current locale of Symfony's `LocaleSwitcher`, and of
  PHP's default locale only without one: a sub-request in another language, which leaves PHP's default locale behind,
  no longer changes the language of the rest of the page. `symfony/translation-contracts` is required.

## 0.1.3-alpha - 2026-12-01

### Security

- Requires `phil/geo` 0.1.1-alpha, which puts a timeout on its HTTP adapters and no longer sends a private address to
  ipstack; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-27

### Changed

- The ORM mapping of `Coordinates` is written in Doctrine attributes, on `Infrastructure\Doctrine\CoordinatesEmbeddable`,
  instead of `config/doctrine/Coordinates.orm.xml`, which is removed: `Infrastructure\Doctrine\CoordinatesMappingDriver`
  reads them for `Coordinates`, and a compiler pass of the bundle adds it to the default entity manager when the ORM is
  configured and `doctrine_mapping` is on (`PhilGeoBundle::DOCTRINE_MAPPING`). The columns are unchanged. Nothing is
  prepended to `doctrine.orm.mappings` any more; an application that declared the `PhilGeo` mapping on another entity
  manager adds the driver with `DoctrineOrmMappingsPass` instead.

## 0.1.1-alpha - 2026-11-25

### Added

- `phil_geo.http`: `client`, the HTTP client of the geocoders, of ipstack and of the MaxMind updater (`http_client` by
  default), `timeout` (3 seconds) and `max_duration` (5 seconds), handed to each adapter as its `Timeouts`;
  `DatabaseUpdater::TIMEOUT`, 30 seconds of wait for a byte of the download. `GeocodingServices::register()` takes the
  `http` configuration, last and optional.

### Changed

- A test of a directory that cannot be written is skipped when the tests run as a user who writes there anyway, such as
  root in a container.
- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31, …).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Security

- The geocoders and ipstack ran on `http_client` without a timeout: a slow provider held a worker until
  `default_socket_timeout`, 60 seconds. They take the timeouts of `phil_geo.http`.

## 0.1.0-alpha - 2026-11-11

### Added

- `Coordinates` as a Doctrine embeddable, `config/doctrine/Coordinates.orm.xml`.
- `PhilGeoBundle`, extension alias `phil_geo` (`doctrine_mapping`).
- Geocoding: `phil_geo.geocoding` — `providers` (`nominatim`, `google_maps`, `opencage`, `here`, `mapbox`,
  `azure_maps`, `adresses_quebec`, `photon`, `nrcan`), their options and a `cache` — and `phil_geo.ip_locator.ipstack`,
  whose `base_url` defaults to `https://api.ipstack.com`; `GeocodingServices` registers the providers, the chain, the
  cache, `Geocoder` and `IpLocator` on `http_client`. The keys are required for `opencage`, `here`, `mapbox` and
  `azure_maps`; `phil_geo.geocoding.photon` (`base_url`, `limit`, `languages`) needs no key, nor
  `phil_geo.geocoding.nrcan` (`base_url`, `limit`), Natural Resources Canada. The configuration refuses a
  `cache.pool` when the providers include `mapbox` without `permanent`, whose terms forbid keeping its temporary
  answers.
- `phil_geo.ip_locator.maxmind` (`database`, `locale`): a MaxMind city database on the server as the `IpLocator`,
  before ipstack; `Database` autowired.
- `CoordinatesType` and `CoordinatesTransformer`.
- `GeoExtension`: `geo_distance()`, `format_distance`, `geo_attributes()`, and the Twig function `geo_schema`:
  schema.org data for JSON-LD. `format_distance` builds one number formatter per locale and keeps those of 64
  locales at most, and rounds before choosing the unit: 999.6 m is `1 km`.
- The Stimulus controller `distance-sort` and its module `distance.js`, in `assets/`; `formatDistance()` rounds
  before choosing the unit and reads a Symfony locale such as `fr_CA` as `fr-CA`.
- `phil:geo:maxmind:update` and `DatabaseUpdater`: the latest MaxMind database downloaded with the account
  (`account_id`, `license_key`, `edition`, `download_url`), checked against its SHA-256, read out of its archive and
  renamed over the old one; nothing downloaded when it is already the latest. Both are registered only with
  `account_id` and `license_key`, so a database that is only read needs no `http_client`; the account takes both
  settings, and a `database`, or the configuration is refused. `DatabaseUpdater` holds a lock on `<database>.lock`
  and writes its archive and extracted file under names of their own, so two runs never remove or read each other's
  files; the second fails at once. Its licence key is `#[SensitiveParameter]`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
