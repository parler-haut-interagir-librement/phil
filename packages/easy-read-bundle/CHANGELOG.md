# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/easy-read-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.1.1-alpha - 2026-12-22

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.1.0-alpha - 2026-12-18

### Added

- `PhilEasyReadBundle` and its configuration `phil_easy_read`: the store, the connection and the table prefix; the
  approvals of readers an easy-read version needs, 1 to 20; the locales of the draft form; the rules of the checker,
  the limits of the measuring ones by level, and the rules of the house style by service; the passive voice left out
  by default, since it also finds the French verbs of motion that take "être"; the address of the easy-to-read logo.
- `EasyRead` and `Checker` of `phil/easy-read` as public services, on the clock of Symfony and its event dispatcher.
- `DbalEasyReadStore` and `EasyReadTables`: the versions and the reviews of their current round in two tables of
  Doctrine DBAL, one validated version per content item, level and locale under a unique index, `ValidationConflict`
  when a concurrent review validated another first; identifiers in `utf8mb4_bin` and the text in a MEDIUMTEXT on
  MySQL; `StoredVersionUnreadable` for a row the bundle never writes. `EasyReadSchemaListener` adds the tables to the
  schema of the ORM.
- `DraftType`, `ReviseType`, `JustificationsType` and `ReviewType`, the forms of the workflow, each giving what one
  method of `EasyRead` takes and checking the bounds of the library on each field; `LinesTransformer` and
  `FormErrors`.
- `phil_easy_read_current()`, `phil_easy_read_logo()` and the template `@PhilEasyRead/version.html.twig`: the validated
  version beside its source, in its language, with the logo only on an easy-read version its readers approved.
- The translations of the domain `phil_easy_read`, in English and in French.
- `EasyReadPrivacy`, the export and the erasure of `phil/privacy-bundle`: a member's versions without the other members
  they name, and their name taken off the versions and the reviews.
- The Flex recipe.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Security

- Refuses `symfony/form` before 8.2.2 when installed: the package runs it when the application has it, and the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`.
