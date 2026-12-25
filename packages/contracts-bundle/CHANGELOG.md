# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/contracts-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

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
