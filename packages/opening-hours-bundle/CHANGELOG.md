# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/opening-hours-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `symfony/form` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`.

## 0.2.0-alpha - 2026-12-01

### Added

- A property typed `OpeningHours` maps to `phil_opening_hours`, so that its `#[ORM\Column]` names no type: the bundle
  adds its class to the shared typed field mapper `phil.doctrine.typed_field_mapper`, chained after the application's,
  once the type is registered. A column that names its `type` keeps it.

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6,
  `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

### Fixed

- The day labels of `OpeningHoursType` only have their first letter made a capital: `Segunda-feira` in Portuguese
  rather than `Segunda-Feira`. Those labels and the `heading` of `opening_hours_week` take their capital by the rules
  of the language, through `symfony/string`, now required: the dotted `İ` of Turkish, the `IJ` of Dutch. `ext-mbstring`
  is no longer required.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilOpeningHoursBundle`, extension alias `phil_opening_hours`, with the key `default_timezone`.
- `OpeningHoursColumnType`.
- `OpeningHoursType` and its transformers.
- `Intl`, which keeps its ICU formatters by language and style.
- `OpeningHoursExtension`, which takes a `ClockInterface`, the container's `clock` service, with no fallback to the
  system's time: `opening_hours_week()` gives each row a `heading`, its days with only their first letter made a
  capital, and `opening_hours_specials()` reads the moment in the place's time zone; the template
  `@PhilOpeningHours/table.html.twig`, which prints each row's heading.
- The labels and messages in English and French, in `translations/`.
- The documentation in `doc/`, one file per topic, indexed by the README; the README, `doc/installation.md` and the
  composer suggestions say that with Twig the container needs a `clock` service, `symfony/clock`'s.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
