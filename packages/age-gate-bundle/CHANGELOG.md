# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/age-gate-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Fixed

- The notice of the form says what is kept: the range, how it was given and the time of the answer. It named the range
  alone. A translation of `form.privacy` made by the site is to be read again.
- The documentation says that adding a threshold can leave an answer already given undetermined.

## 0.1.1-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-16

### Added

- `PhilAgeGateBundle` and its configuration `phil_age_gate`: the site's thresholds, checked as increasing ages from 1
  to 150, the store and the form.
- `AgeCheck`: the decision for a content item, from the visitor's signal for the visit; `AgeRestrictedInterface`, a
  content item with a minimum age.
- `SessionAgeSignalStore`: the signal in the Symfony session, read only from a session the visitor already has, and
  dropped when it cannot be read back.
- `AgeGateVoter`: `PHIL_AGE_GATE` on a minimum age or an `AgeRestrictedInterface`, its reason naming the decision.
- The Twig functions `phil_age_gate()`, which writes the decision, and `phil_age_gate_form()`, the neutral form: every
  bracket, none checked, until the visitor answers.
- `DeclarationController`: the bracket chosen kept unless a signal already stands, behind a CSRF token, and the visitor
  sent back to a page of the site only.
- `RequirementsPass`: the form refused without the CSRF protection.
- The catalogs `phil_age_gate` in English and French.
- The Flex recipe: the bundle, its configuration and its route.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
