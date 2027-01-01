# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/age-gate` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.1-alpha.

### Fixed

- `AgeSignal::fromArray()` takes the three fields in any order: a JSON column of MySQL or PostgreSQL gives them back in
  its own, and the signal was refused.

## 0.1.0-alpha - 2026-12-16

### Added

- `AgeBracket`: an age range in whole years from 0 to 150, the upper end open for the last bracket, written and read
  back as a key such as `14-17` or `18+`, and whether it has wholly reached an age.
- `AgeBrackets`: contiguous brackets cut at the site's thresholds, `quebec()` at 14 and 18, and the bracket of an
  answer.
- `AgeGate` and `AgeDecision`: the minimum age of a content item, which must be a threshold, and its decision —
  allowed, refused, a signal needed, or undetermined.
- `AgeSignal`: a bracket, its `AssuranceMethod` and its moment in UTC to the second, with no date of birth, written
  for a store and read back from it strictly.
- `AssuranceMethod`: declaration, inference, estimation and verification, after ISO/IEC 27566-1, ranked.
- `AgeDeclarations`: the first answer stands for the visit; only a signal of a stronger method replaces it.
- The `AgeSignalStore` port and `InMemoryAgeSignalStore`.
- `AgeGateException`, `InvalidAgeBracket` and `InvalidAgeSignal`.
- The fuzz target `age-gate-signals`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
