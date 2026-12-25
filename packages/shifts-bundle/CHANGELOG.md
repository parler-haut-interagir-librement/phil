# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/shifts-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Changed

- The documentation shows `ShiftCard` without `isCard`: its `article` is a card by itself with `phil/ux-css` 0.9.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

## 0.3.0-alpha - 2026-12-22

### Added

- Punches and hours, on phil/shifts' `Hours`: `Application\Hours` records the times a volunteer who held a place
  clocked in and out, in `time_zone`, after midnight on a night shift and across the hour repeated when the clocks fall
  back, with the coordinator who recorded them; `report()` gives a volunteer's report of hours by the day each shift
  started; `phil:shifts:completions` dispatches a `ShiftCompleted` once for each volunteer who held a place on a shift
  ended over the last 30 days, which Tilttek rewards. The tables `phil_shifts_punches`, in the export and erasure of
  phil/privacy-bundle, and `phil_shifts_completions`; removing a shift deletes its punches.

### Changed

- Requires `phil/shifts` 0.4, the minor version released with it, and no earlier one.
- The swap board reads the rosters of its offers in one query, and the page of a roster the absences of its volunteers
  in one: each made one per line. The ports `RosterRepository` and `AbsenceRepository` gain `several()` and
  `countsSince()`.
- A test holds the lists of the shifts, the swap board and the page of a roster to their number of queries, so that no
  query is added for each row. The development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-18

### Added

- Attestations and background checks by role, on phil/shifts' `Requirements`: `attestations.required`,
  `attestations.roles_with_minors`, `attestations.check_months` and `attestations.notice_days`; a volunteer who lacks
  them is refused with `shift.attestation_required` or `shift.background_check_required` on every path into a shift, a
  coordinator's assignment and the swap board included, and left out of the allocation. `Application\Attestations`
  records them — of a check, only its date and its result —, and `phil:shifts:attestations`, run daily, dispatches an
  `ExpiryNotice` once for what expires soon, then purges what expired. The tables `phil_shifts_attestations` and
  `phil_shifts_background_checks`, in the export and erasure of phil/privacy-bundle.

### Changed

- Accepts `phil/shifts` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/form` before 8.2.2 when installed: the package runs it when the application has it, and the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/shifts` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/security-core` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.

## 0.1.2-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-02

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Suggests `ext-intl`, with which the translator formats the ICU messages of the labels that follow a count.

### Fixed

- The labels that follow a count (`shift.minutes`, `shift.places_left`, `mine.served`, `manage.interested`) are ICU
  messages of the catalogue `phil_shifts+intl-icu`, given `{count}`: a count of 0 no longer makes the translator throw
  an `InvalidArgumentException`, which answered 500, and French puts 0 and a fraction in the singular, as its plural
  rules ask. A number is printed in the format of the locale (`1,000,000`, `1 000 000`). An application that overrides
  one of these keys moves it to its own `phil_shifts+intl-icu` catalogue, in ICU MessageFormat. Each plural names the
  category `one` beside its exact `=1`, as the plural rules of English and French ask for whole numbers.

## 0.1.0-alpha - 2026-11-27

### Added

- `PhilShiftsBundle` and its configuration `phil_shifts`: the connection, the person signed in, the allocator, the
  pages, the time zone of the pages and of the form, the rest between two fixed shifts, the roles of the volunteers and
  of the coordinators, the source of birth dates with the age of majority, and the threshold and window of the
  absences; a compiler pass that refuses the pages without CSRF protection, Security or Forms.
- `ShiftsTables`, `ShiftsSchemaListener`, `DbalRosterRepository`, `DbalSwapRepository`, `DbalGuardianRepository`,
  `DbalAbsenceRepository` and `DbalTransaction`: the shifts with their rosters, the rows of their places, the offers of
  the swap board, the contacts of the guardians and the absences through Doctrine DBAL, their instants in UTC, each write over the revision read, a completed swap written with its roster in one transaction.
- `Rosters`: shifts planned, corrected and removed; sign-up, interest, assignment, withdrawal and allocation, a fixed
  shift that overlaps one the volunteer holds refused, a minor without the consent of a guardian and a volunteer past
  the threshold of absences refused, a write done again from a fresh read up to three times, and the events dispatched
  once stored.
- `Minors`, `BirthDates` and `GuardianContact`: a volunteer who is a minor on the day of a shift, by the birth date the
  application gives, joins it once the contact of a guardian — a name, a telephone number or an email address — is
  recorded with their consent.
- `Absences` and `Absence`: unannounced absences recorded by a coordinator once a shift started, counted over a window,
  a threshold past which a volunteer no longer joins a shift by themselves, and the lift of the block by an organiser.
- `SwapBoard`: offers made, taken, approved, refused and cancelled, the board of the offers still valid, and a place that
  would overlap a shift of the volunteer who takes it, or that a minor without consent or a blocked volunteer would
  take, refused.
- The volunteers' pages — the shifts to come, a shift, one's own shifts and hours, the swap board — and the
  coordinators' pages — every shift, the form of a shift, a roster with its absences and blocks, the swaps to
  approve —, plain Twig forms with CSRF
  tokens that work without JavaScript, the reason of a refusal announced to screen readers.
- `ShiftType`: the form of a shift in the configured time zone, the library's refusal added to the form.
- The components `PhilShifts:ShiftCard` and `PhilShifts:MyShifts`, with Symfony UX Twig Component.
- `AllocateInterest` and its handler: the allocation through Messenger, carrying the identifier of the shift only.
- `ShiftsVoter`, `TokenCurrentPerson` and `CurrentPerson`: who volunteers, who coordinates, and the roles a shift
  requires read from the token.
- `phil:shifts:import`: a plan in the format `phil-shifts/1` imported, the shifts that exist kept or corrected.
- `ShiftsPrivacy`: a volunteer's shifts, offers, guardian's contact and absences in the export and the erasure of
  phil/privacy-bundle.
- The translations in English and French, the Flex recipe in `recipe/0.1`, and the documentation in `doc/`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
