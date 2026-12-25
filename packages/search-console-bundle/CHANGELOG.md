# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/search-console-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Security

- Refuses `phil/reporting-bundle` before 0.4.5-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

## 0.1.1-alpha - 2026-12-22

### Fixed

- The last day of a period is right around a change of time, when the clock runs in a timezone that has one: it was an
  hour off.

## 0.1.0-alpha - 2026-12-18

### Added

- `DailyCopy`: copies a property for each of its types of search, from the day after the latest final day held — or
  the `initial_days` of the first copy — to yesterday, Search Console's day; the totals of each day read grouped by day
  alone, the detailed rows by day and the `dimensions` configured, the most clicked first, cut at `max_rows`; each day
  replaced whole, a day without impressions kept with zeros, the latest days kept provisional and replaced at the next
  copy; `CopyReport` and `TypeCopy` say what it wrote.
- `Properties`: the properties of the configuration, each with the client of `phil/search-console` built with its own
  credentials — a service account's JSON key, with an optional delegated subject, a refresh token, or the
  application's `AccessTokenProviderInterface` —, built the first time it is asked for.
- `Domain\Contract\FigureStoreInterface`, with `DbalFigureStore` on two tables (`FigureTables`, added to the schema the
  ORM generates by `FigureSchemaListener`) and `InMemoryFigureStore`; `forget()` removes every figure of a property.
- `PropertySettings`, `DayFigures`, `Totals` (the position weighed by the impressions) and `Measure`; the exceptions
  `InvalidSettings` and `UnknownProperty` under `SearchConsoleBundleException`.
- The message `CopySearchConsole` and its handler, which fails for good what another try cannot mend and lets Messenger
  retry a spent quota; the schedule `phil_search_console` of Symfony Scheduler; the command `phil:search-console:copy`.
- `SearchConsoleMetric` and `SearchConsoleSeries`: the clicks, impressions, click rate and average position of each
  property, and its clicks and impressions day by day, for the dashboards of `phil/reporting-bundle`.
- The configuration `store`, `connection`, `http_client`, `clock` and `properties`, each property with `site_url`, its
  credentials, `search_types`, `dimensions`, `initial_days`, `max_rows`, `schedule` and `widgets`.
- The Flex recipe in `recipe/0.1`: the bundle registered and `config/packages/phil_search_console.yaml`, its example
  property commented.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.
- Requires `phil/safe-http` 0.5, the minor version published on 2026-12-15, and no earlier one.
