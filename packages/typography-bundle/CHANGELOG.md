# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/typography-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- The development requirements accept `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.4-alpha - 2026-12-22

### Changed

- The development requirements take `phil/ujo` 0.3, the minor version published on 2026-12-18, and no earlier one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires the latest minor of each dependency (`symfony/translation-contracts` 3.8), and of each development
  requirement (`twig/twig` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- Requires `phil/typography` 0.3, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/ujo` 0.2, the minor version published on 2026-12-15, and no earlier one.

## 0.1.2-alpha - 2026-11-18

An optional key, on `phil/typography` 0.2.

### Added

- The `max_bytes` configuration: the longest text the typographers and the filters fix, in bytes, 1 MiB by default —
  the default of `phil/typography` —, a positive integer checked when the container is built, given to `Typographers`.
- The section [Ceiling of a text](doc/configuration.md#ceiling-of-a-text) of the configuration page.

### Changed

- `phil/typography` 0.2 is required: a text longer than its ceiling is refused by `InputTooLarge`.

## 0.1.1-alpha - 2026-11-17

Documentation only.

### Changed

- The README, in English and in French, says what the package does, without the wording of its first drafts.
- `CONTRIBUTING.md` says what the package does and how to work on it, without the wording of its first drafts.

## 0.1.0-alpha - 2026-11-11

### Added

- The services `Typographers`, `Typographer` for the default locale, and `phil_typography.typographer.<locale>` for
  each configured locale, also injected into an argument named after it.
- `PhilTypographyBundle` and the `phil_typography` configuration: `default_locale`, `hyphenation`,
  `experimental_hyphenation`, `protected_tags`, fixer names by locale checked against the presets, and the `ujo`
  integration with its locale, the current one when null.
- The Twig filters `typography`, on HTML with what is not marked safe escaped first, and `typography_text`, on plain
  text, each with an optional locale; without one, the current locale of Symfony's `LocaleSwitcher` — the request's,
  or the one `runWithLocale()` sets —, and `default_locale` when the translator is not installed.
- `TypographyHtmlFilter` and `UjoFilterPass`: the typographer of a locale, or of the current one, run on the HTML of
  every UJO document that `phil/ujo-bundle` renders.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
