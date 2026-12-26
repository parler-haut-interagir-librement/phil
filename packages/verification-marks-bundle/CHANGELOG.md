# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/verification-marks-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.3-alpha.

### Changed

- The development requirements take `phil/organizations-bundle` 0.6, the minor version its main branch opens, and no
  earlier one.

## Unreleased

The next version is 0.1.2-alpha.

### Changed

- The development requirements take `phil/organizations-bundle` 0.5, the minor version released with it, and no earlier
  one.
- The notices of the pages are marked `data-slot="alert"`, without the class `isAlert`, which `phil/ux-css` 0.9 no longer
  has. They need `phil/ux-css` 0.8 or later: with an earlier one, they lose their look.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.1.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/organizations-bundle` 0.4, the minor version released with it, and no earlier
  one.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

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
- The Twig functions `verification_marks()` and `is_automated_account()`, on a service tagged `twig.runtime`, and the
  template `_marks.html.twig`.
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
- The proof file of the site's own domain, `/.well-known/<name>.txt`, served by phil/well-known-bundle with
  `well_known`: one line `<name>=<token>` per token of the configuration, by host; a `404` without one. The build stops
  when phil/well-known-bundle is not registered.
- `OrganizationNamesInterface`, `OrganizationsBundleNames` on the store of phil/organizations-bundle when it is
  registered, the option `organizations` and the Twig function `verification_mark_organization()`: a membership mark
  shows the organization's name, else its key. `_marks.html.twig` is documented as the template an application
  replaces.
- `ExpiredChallengesInterface`: each round of rechecks removes the expired domain challenges, by their indexed expiry;
  `RecheckReport::$expiredChallenges` and the command say how many.

### Security

- The fifty standing marks of a subject are kept by the table: `standing_slot` gives each standing mark a place, 0 to
  49, unique per subject, so two requests that read the count at once no longer give a fifty-first mark; the request
  that loses the last place gets `MarkLimitReached`.
- Granting, recognizing and revoking on the verifiers' page need `IS_AUTHENTICATED_RECENTLY`: a session left open past
  `security.recent_authentication_lifetime`, or a remembered member, is sent to sign in again.
- An expired domain challenge, which still names a subject and a domain, no longer stays in the table until the subject
  starts again or is erased.
- Requires `phil/safe-http` 0.5.1-alpha or later, its latest security release.
