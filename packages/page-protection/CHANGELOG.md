# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/page-protection` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Fixed

- The documentation says that a name written in a reason outlives the erasure of the member.

## 0.1.1-alpha - 2026-12-16

### Security

- Requires `phil/content-access` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-08

### Added

- `ProtectionDecider`: every protection that holds passed, the strictest first, each level evaluated once per
  decision; the protection that stops shown, or the strictest when the person passes; the cascade of editing from the
  including pages, 8 levels and 256 pages at most, each page once, read in one call to the store.
- `Protections`: protecting, changing and lifting, asking the level of the people who protect, the level set and the
  level in place; a level that left the catalogue changed or lifted only by the strictest; `journalOf()`,
  `purgeExpired()` by batches of 500, 1 000 at most, and `forgetMember()`.
- `Protection`, with a mandatory reason of 1 to 500 characters, an optional end, its start included and its end
  excluded; `Gesture` (`Edit`, `Move`, `Delete`, `Create`) and `Subject`, with `title:<slug>` for creation.
- `Level` and `Levels`: rules of `phil/rules` on the conditions of `phil/content-access`, 1 to 32 levels ranked by their
  order, a retired level stricter than every other.
- `ProtectionDecision`, `JournalEntry` and `JournalAction`.
- `Contract\ProtectionStoreInterface`, `Contract\JournalInterface`, `Contract\InclusionsInterface` and their in-memory
  implementations.
- `Event\PageProtected`, `Event\ProtectionLifted` and `Event\ProtectionExpired`, identifiers only.
- `Exception\PageProtectionExceptionInterface`, `InvalidProtection`, `InvalidLevels`, `ProtectionRefused` and
  `UnknownProtection`.
- The benchmark `PageProtectionBench`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
