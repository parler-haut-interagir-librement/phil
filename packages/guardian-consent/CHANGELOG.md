# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/guardian-consent` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `SweepReport` counts the members without an address, `$handoverWithoutAddress`, and names those whose notice failed
  with the class of the exception, `$handoverFailures`. `Minor` and the export gain when the notice was last tried.

### Changed

- **Breaking:** `Notifier::sendHandoverNotice()` returns whether a message left, and `MinorStore` gains
  `claimHandover()` and `markHandoverNoticed()`.
- Requires `phil/ddd` 0.1, the vocabulary shared by the libraries and bundles that model a domain. `InvalidConsent`,
  `InvalidIdentifier`, `ConsentNotRequired`, `ExpiredRequest` and `NotAGuardian` implement
  `Phil\Ddd\Exception\DomainError`: an application catches them with the other errors of the domain in a single `catch`.
  `InvalidConfiguration`, `UnknownJurisdiction` and `InvalidToken`, a setting and a link that opens nothing, are not
  errors of the domain and stay as they were.

### Fixed

- The handover notice is recorded once it has left, no longer before. A notice that fails is tried again by the next
  sweep, and no longer stops the others.
- A member without an address is no longer counted as told; the notice leaves when they have one.
- A member who has already confirmed their choices is no longer asked to confirm them by the sweep.
- A member erased, or who confirms their choices, while a sweep sends the notices is no longer put back as they were.

### Security

- A refusal drops the other waiting requests that ask the feature refused: a yes to an older link no longer opens it.
  `decide()` also refuses a request sent before that refusal.
- Correcting a date of birth forgets a handover made before the corrected age of consent: the choices a member made too
  young no longer apply again without their confirmation.

## 0.1.3-alpha - 2026-12-16

### Security

- A link sent before a withdrawal no longer grants the feature again. `revoke()` recorded the withdrawal but left the
  requests still waiting, so that answering one sent earlier — a link still in the guardian's mailbox — granted the
  feature again. A withdrawal now drops, in one call to `Transactions::run()`, the waiting requests that ask the
  feature, whole: the member asks again for their other features. `decide()` checks besides, in the transaction that
  uses the token up, that no guardian withdrew any of the request's features at or after the instant it was sent, and
  otherwise uses the request up without a proof and throws `InvalidToken`, for a request written at the same time as
  the withdrawal.

## 0.1.2-alpha - 2026-11-29

A guardian's answer is written whole: a write that fails no longer uses the link up over an answer half recorded.

### Security

- `GuardianConsent::decide()` removes the request and records the proof of each feature in one call to the new
  `Contract\Transactions::run()`: when a write fails, the transaction rolls back and the confirmation link answers
  again. `handOver()` writes the member's proofs, drops their requests and records the handover the same way.
  `NoTransactions`, the default, runs the work as it comes, for the stores in memory; stores in a database get an
  adapter on their connection.

## 0.1.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`symfony/service-contracts` 3.8).

## 0.1.0-alpha - 2026-11-20

### Added

- `CalendarDate` and `LeapDayRule`: days of the calendar, read from `YYYY-MM-DD` or from an instant in a time zone,
  their anniversaries, with 29 February on 1 March or on 28 February in a common year, and the whole years completed.
- `Jurisdiction` and `Jurisdictions`: the age of consent, the age of majority, the time zone and the leap-day rule of
  a place named by its ISO 3166 code, with Quebec — 14 and 18 — as the default.
- `AgeAssessment` and `AgeBracket`: a member's age from a date of birth that is not kept, below the age of consent,
  from it to majority, or adult.
- `MemberId` and `GuardianId`, stable identifiers that refuse an `@`; `Guardian`, `Feature` and `NoticeVersion`.
- `GuardianConsent`: `register()`, `minor()`, `status()`, `allows()`, `request()`, `open()`, `decide()`, `revoke()`,
  `handOver()` and `sweep()`, with consent feature by feature, refused by default, five requests waiting at most, a
  configurable lifetime and retention, and the handover on the day of the age of consent.
- `ConsentStatus`, `Minor`, `ConsentRequest`, `ConsentProof`, `Decision`, `Actor` and `SweepReport`.
- `ConfirmationToken` and `TokenHasher`: signed, single-use confirmation links whose verifier is stored as its
  HMAC-SHA-256 under the application's key, with key rotation.
- The ports `MinorStore`, `RequestStore`, `ProofStore`, `Notifier`, `GuardianLink` and `SubjectRights`; the stores in
  memory, which implement `ResetInterface`; `NoGuardianLink`; and `GuardianConsentRights`, the access and erasure of
  what the library keeps on a member or a guardian.
- The events `ConsentRequested`, `ConsentDecided`, `ConsentRevoked`, `RequestErased`, `HandoverDue` and
  `HandoverCompleted`, carrying identifiers only.
- `GuardianConsentException`, implemented by `InvalidIdentifier`, `InvalidConsent`, `InvalidConfiguration`,
  `UnknownJurisdiction`, `InvalidToken`, `ExpiredRequest`, `ConsentNotRequired` and `NotAGuardian`.
- A fuzz target for the reader of confirmation tokens.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
