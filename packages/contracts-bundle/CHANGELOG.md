# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/contracts-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.

## 0.2.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).
On PostgreSQL, there is nothing to run.

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.
- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Security

- On MySQL and MariaDB, the export of the data of `ann` no longer holds the contracts and the signatures of `Ann`: these
  columns set no collation, so that they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- The contracts of a party and the signatures of a person are never read under an identifier that differs by final
  spaces only, which `utf8mb4_bin` ignores.

## 0.1.0-alpha - 2026-12-18

### Added

- Templates configured under `phil_contracts.templates`: a code, a version, a title, a text, Markdown or HTML body
  whose `{{ field }}` values are escaped for its format, the roles that sign in order, a sequential or parallel order,
  a deadline and a term; a wrong template fails when the container is built.
- Contracts drafted from a template's current version, their document fixed with its SHA-256 and the version kept;
  statuses computed from dates (draft, sent, declined, expired, in force, ended, terminated).
- Signing links: a random token of 256 bits, its SHA-256 only stored, sent in order or all at once; opening journalled
  once; a signature bound to the hash of the document shown, with the typed name, the IP address and the browser; a
  link that signs once and closes when the contract is declined, withdrawn or expired.
- Reminders with a new link that replaces the previous one, expiry recorded once at the deadline, withdrawal,
  termination, renewal from the end, and an ending told once per end.
- The journal of every step, and the certificate of completion as data or text.
- Events `ContractSent`, `SignatureRequested`, `SignatureRecorded`, `ContractCompleted`, `ContractDeclined`,
  `ContractExpired`, `ContractTerminated`, `ContractRenewed` and `ContractEnding`; the command
  `phil:contracts:follow-up`.
- Storage on the Doctrine ORM, mapped on the domain models; the contracts and signatures in an access request of
  phil/privacy-bundle.
- The fuzz targets `contract-signing-token` and `contract-template-html`.
- The package skeleton, its documentation in `doc/`, and `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`,
  each with its French twin beside it.
