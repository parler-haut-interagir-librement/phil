# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/accessibility-info` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `Gap::reference()`: the subclause and item of CAN-ASC-5.2.1:2026 that ask for the piece, such as `13.2 a) i`,
  read from the full text of the standard; the standard page gives each reference.

## 0.1.0-alpha - 2026-12-15

### Added

- `AccessibilityInfo`: the information of a venue or an event, modelled on what CAN-ASC-5.2.1:2026 asks to publish,
  always valid — each id once, 50 photos, 50 entrances, 100 toilets and 100 disruptions at most, one offer per
  feature —; each piece added, replaced or removed by its id, every change through the same rules.
- `Entrance` and `Toilet`: measured in millimetres — steps, step height, clear door width — rather than judged, with
  the wheelchair summary in `Level` (OpenStreetMap's yes, limited, no) and `stepFreeEntrances()`.
- `Offer`, `Feature` and `Availability`: 21 supports and facilities, always there or on request with up to 90 days of
  notice.
- `Photo`, always with its description; `Sensory`; `Contact`, reached by email or phone; `Consultation`;
  `ServiceDogs`, admitted, or restricted with the alternative offered.
- `Disruption`: a notice with its estimated end, alternatives and contact, all required (clause 11);
  `currentDisruptions()`, the soonest first.
- `Gap` and `gaps()`: the 14 pieces the standard asks to publish that are still missing, each with its clause;
  `isComplete()`.
- `answer()` and `View\Answer`: what the information says about each need a visitor names, and whether it is to
  arrange.
- `View\SchemaOrg`: the schema.org `amenityFeature` values of the information.
- `AccessibilityInfoJson`: the stored form, strict, each error with its place; 2 MiB at most, refused before it is
  read.
- `AccessibilityInfoException`, `InvalidAccessibilityInfo`, which names the place, and `UnknownEntry`.
- The fuzz target `accessibility-info-json`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
