# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/recurrence-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.4-alpha.

**When upgrading**: run the migration that the next `doctrine:migrations:diff` writes, which widens the columns of type
`phil_rrule` to 1024 characters and keeps every row.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- A rule of up to 1024 characters is stored, whose lists of days or positions an imported calendar may hold; a longer
  one is refused with an `InvalidRule` before the query. Beyond 255 characters, the database refused it, or MySQL cut it
  outside its strict mode, and the rule could no longer be read.

## 0.2.3-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-16

### Security

- Requires `symfony/form` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`.

## 0.2.1-alpha - 2026-12-02

### Fixed

- The places of the French catalogue `phil_recurrence+intl-icu` (`recurrence.nth_day`, `recurrence.month_day`,
  `recurrence.month_day_from_end`, `recurrence.set_position`) are `selectordinal` arguments, as in English, and name the
  category `one` beside their exact `=1`, as the ordinal rules of French ask: the first day of the month reads “le 1er”
  and a far place “le 21e”.

## 0.2.0-alpha - 2026-12-01

### Added

- A property typed `RecurrenceRule` maps to `phil_rrule`, so that its `#[ORM\Column]` names no type: the bundle adds its
  class to the shared typed field mapper `phil.doctrine.typed_field_mapper`, chained after the application's, once the
  type is registered. A column that names its `type` keeps it.

### Changed

- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.1.2-alpha - 2026-11-24

### Changed

- The Node tests resolve `@hotwired/stimulus` to their stub with a synchronous hook given to `module.registerHooks()`,
  on the loading thread, instead of `module.register()`, which Node deprecates (DEP0205).
- Requires the latest minor of each dependency (`symfony/translation-contracts` 3.8), and of each development
  requirement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31).

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.

## 0.1.0-alpha - 2026-11-11

### Added

- `RuleDescription`, which keeps one ICU formatter per language, pattern and time zone, 64 at most; `describe()` and the filter
  `rrule_text` take the time zone of the first occurrence, in which an end time is written as a day. The words of
  places from the end: *l’avant-dernier dimanche*, *le 3e jour en partant de la fin*, *the 3rd Saturday from the
  end*, *keeping the last and the first*.
- The ICU messages and labels in English and French, in `translations/`; the messages of places
  `recurrence.nth_day` and `recurrence.set_position` take `n` and `from_end`.
- `RecurrenceRuleColumnType`.
- `PhilRecurrenceBundle`, extension alias `phil_recurrence`.
- `RecurrenceRuleType` and `RecurrenceRuleTransformer`, which gives back the rule it showed when its fields come back
  meaning the same, so saving a form without touching a richer rule — *Friday the 13th*, set positions, a week
  start, an end time — keeps it as it was. The `interval` and `count` fields go from 1 to 9999, and a rule beyond
  makes the form invalid instead of being stored.
- The Stimulus controller `recurrence`, in `assets/`.
- `RecurrenceExtension`, with the Twig function `rrule_schema`: schema.org data for JSON-LD.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
