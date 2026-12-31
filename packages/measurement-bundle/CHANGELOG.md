# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/measurement-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.4-alpha.

### Fixed

- A measurement shown converted and submitted unchanged keeps its exact value: it was read back from the six decimals
  shown, so saving a form changed a weight nobody had touched.
- The two fields of `MeasurementType` have a label, in English and in French, in a group named after the measurement: a
  screen reader gave them no name. The labels are visible; a form theme can hide them, not remove them.

## 0.2.3-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-16

### Security

- Requires `symfony/form` and `symfony/validator` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/form`
  `CVE-2026-151734` and `CVE-2026-149616`; `symfony/validator` `CVE-2026-151738` (high).

## 0.2.1-alpha - 2026-12-02

### Changed

- `symfony/translation` is required, no longer suggested: its `LocaleSwitcher`, whose locale `format_measurement` and
  `preferred_units` follow when given none, is always there to give the page its locale back after a sub-request. PHP's
  default locale serves only an application that turns the translator off.

### Fixed

- `format_measurement` without a locale, and `preferred_units` without a region, follow the current locale of
  Symfony's `LocaleSwitcher`, and PHP's default locale only without one: a sub-request in another language, which
  leaves PHP's default locale behind, no longer changes the language or the units of the rest of the page.
  `symfony/translation-contracts` is required.

## 0.2.0-alpha - 2026-12-01

### Added

- A property typed `Measurement` maps to `phil_measurement`, so that its `#[ORM\Column]` names no type: the bundle adds
  its class to the shared typed field mapper `phil.doctrine.typed_field_mapper`, chained after the application's, once
  the type is registered. A column that names its `type` keeps it. The mapping waits on
  `phil_measurement.doctrine_type`, since the bundle registers the type when the kernel boots.

## 0.1.0-alpha - 2026-11-27

### Added

- `PhilMeasurementBundle` and its configuration `phil_measurement`: the units and families added to those of the
  library, the unit of each sales channel, checked when the container is built, and the services of the registry, the
  channels, the CLDR preferences and the formatter.
- `MeasurementType`, the form type of a value read in the request's locale, never as a float, and a unit offered by
  family, by list or alone, starting on the unit of a channel.
- `MeasurementRange` and `MeasurementUnit`, the constraints of a measurement's bounds, family and unit, with their
  messages in English and French.
- The Twig filters `format_measurement`, `measurement_in_channel` and `preferred_units`.
- `phil_measurement`, the Doctrine column type of a measurement as its exact text, read back by the application's
  registry.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
