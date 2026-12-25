# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/timezone-display-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.1.1-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-16

### Added

- `PhilTimezoneDisplayBundle` and its configuration `phil_timezone_display`: the site's zone, the date and time
  styles, the store, the account and the offer.
- The Twig functions `phil_local_time()` and `phil_event_time()`, which write a `<time>` element the `local-time`
  controller rewrites; `phil_displayed_time()` for a template of the application's own; `phil_time_zone()`.
- `VisitorTimeZone`: the account's zone, else the event's, else the site's, read once per request and reset between
  the requests of a worker.
- The offer of the browser's zone: `phil_time_zone_offer()`, its form hidden until the browser fills it in, and
  `OfferController`, which saves the zone or remembers the refusal behind a CSRF token and sends the visitor back to
  a page of the site only.
- `AccountTimeZoneStoreInterface`, its Doctrine DBAL store in `phil_timezone_display_accounts`, added to the ORM's
  schema, and its store in memory; `CurrentAccountInterface` and the Symfony user's account.
- The export and the erasure of an account's zone through phil/privacy-bundle.
- `TimezoneDisplayBundleExceptionInterface` and `InvalidTimeArgument`.
- The catalogs `phil_timezone_display` in English and French.
- The Flex recipe: the bundle, its configuration and its route.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
