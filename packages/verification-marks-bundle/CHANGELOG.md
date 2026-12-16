# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/verification-marks-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

### Security

- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-18

### Added

- `PhilVerificationMarksBundle` and its configuration `phil_verification_marks`: the store and its connection, the
  subject type, the policy or its verifiers and spokespeople, the name of a domain proof, the profile address by route
  or service, the limits of the reads, the resolver, the member directory, the pages and their layout, the period, the
  grace, the batch and the schedule of the rechecks, the privacy requests; a wrong value stops the build of the
  container, and so do pages without CSRF protection or Security.
- `VerificationMarks` of `phil/verification-marks` as a public service, on the configured store, the policy, the
  Symfony clock and the event dispatcher.
- The proofs: `ProofChecks` reads a site through `SafeProofReader`, on phil/safe-http with its own limits and
  User-Agent, and a domain through its TXT records, by `DnsGetRecordTxt` or the application's `TxtRecordsInterface`,
  then its file; a read that fails is `ProofUnreachable`, never a proof missing.
- `ProfileAddressesInterface` and `RouteProfileAddresses`: the profile address a site links back to.
- `DbalVerificationMarksStore`: the marks and the domain challenges in two Doctrine DBAL tables, one standing mark per
  claim kept by a unique index even when two requests confirm it at once (`StandingMarkExists`), the insert in a
  savepoint, instants in UTC, identifiers and claims compared byte by byte on MySQL and MariaDB, rows the bundle did not
  write refused with `StoredMarkUnreadable`.
- `VerificationMarksTables` and `VerificationMarksSchemaListener`: the tables and their indexes described once and added
  to the schema the ORM generates for their connection.
- The pages, plain forms with a CSRF token: the member's marks, a site to confirm, a domain to prove with its value, its
  record and its file, the account declared automated, a mark taken off; for the verifiers and spokespeople, a mark to
  grant, a member to recognize, a mark to revoke with a reason. Each refusal of the library comes back with its message
  and status.
- The Twig functions `verification_marks()` and `is_automated_account()`, and the template `_marks.html.twig`.
- `MemberDirectoryInterface` and `TokenMemberDirectory`: the member signed in and the member a verifier names.
- The templates in Twig and the messages in English and in French, in the domain `phil_verification_marks`.
- The rechecks of the links and domains whose check is due, the oldest first, a batch at a time, a proof that cannot be
  read kept for a grace period: the message `RecheckMarks` and its handler; the schedule `phil_verification_marks` of
  symfony/scheduler; the command `phil:verification-marks:recheck`.
- `VerificationMarksPrivacy`, with phil/privacy-bundle: the module `verification_marks` exports a member's marks and
  those they issued; its erasure, idempotent, removes their marks and challenges and takes their name off the others.
- The Flex recipe `recipe/0.1`: the bundle registered, its configuration with the hourly rechecks, its routes under
  `/verification`.
- The functional suite: the tables from the ORM's schema, an account declared automated then taken off, a domain proven
  by its record, a private address never read, a mark granted by a verifier.
- The integration suite on MySQL 8.4 and PostgreSQL 17: instants, the unique index inside a transaction, identifiers
  apart by case and accent, the longest claim, the library's whole round.
- The documentation in `doc/`: installation, configuration, proofs, pages, storage, extension points, testing and
  reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
