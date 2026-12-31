# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/scheduling-poll-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.5.1-alpha.

### Changed

- Requires `phil/poll-bundle` 0.6, its latest security release; earlier versions are no longer accepted.

## 0.5.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row. See [Upgrading from 0.4](doc/installation.md#upgrading-from-04).
On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, the export and the erasure of the account `ann` no longer take the answers, the name and the
  address of `Ann`: the column of the accounts set no collation, so that it folded case and accents.
  `BinaryKeysListener` gives it, and the one of the organizers, `utf8mb4_bin`.
- Neither takes what is of an account that differs by final spaces only, which `utf8mb4_bin` ignores.

## 0.4.0-alpha - 2026-12-26

### Added

- `rate_limit`, the limit of the public page of a poll: 30 people per 10 minutes join one poll from one network, on by
  default. Past it, the page answers 429 with `Retry-After` and keeps what was typed.
- The recipe of 0.4, in `recipe/0.4`.

### Changed

- Accepts `phil/access-links` 0.3, the minor version its main branch opens, as well as 0.2.
- The development requirements take `phil/ux-kit-bundle` 0.11, the minor version released with it, and no earlier one.
- **Break.** `Domain\Contract\RespondentRepository::add()` takes the most respondents its poll may have, and returns whether
  the respondent was added: a store of the application counts and writes in one atomic step.
- **Break.** In the `prod` environment, the container of an application that serves the pages does not build while the
  limit counts in a cache pool local to each server, which `cache.app` is by default. Name a pool on a shared store in
  `rate_limit.cache_pool`, or set `rate_limit.single_server: true` when the application runs on one server.
- Requires `phil/rate-limit` 0.2, the minor version its main branch opens, and no earlier one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Security

- The public page of a poll is limited: anyone with its address could join without end, and take every place.
- People who join a poll at the same moment no longer pass `max_respondents`: the places are counted again as the
  respondent is written, under a lock of the row of the poll. Whoever finds no place left is refused as before, and the
  invitation made for them is revoked.
- Requires `phil/calendar-sync` 0.1.8-alpha, its latest security release, at least; earlier versions are no longer
  accepted.

## 0.3.0-alpha - 2026-12-22

### Changed

- **Break.** The pages draw the `Select` recipe of `phil/ux-kit-bundle` where they drew `NativeSelect`, which the kit
  merged into it: install `select` in place of `native-select`. The control is the same `select`, under the `data-slot`
  `select`, its options under `select-option`.
- The development requirements take `phil/ux-kit-bundle` 0.10, the minor version released with it, and no earlier one.

### Fixed

- A slot that ends at midnight stays on its day around a change of time, when the clock runs in a timezone that has one:
  it was an hour off.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.
- Requires `phil/poll-bundle` 0.5.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.3-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/routing` before 8.2.2 when installed: the package runs it when the application has it, and the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/poll-bundle` 0.4.4-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.2-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/privacy-bundle` 0.6 and `phil/ux-kit` 0.9, the minor versions published on
  2026-12-11, and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/mailer` and `symfony/mime` 8.2.2: the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/mailer` `CVE-2026-149610` and
  `CVE-2026-151733`; `symfony/mime` `CVE-2026-149604` (high), `CVE-2026-149605` (high), `CVE-2026-149606` (high),
  `CVE-2026-149607` and `CVE-2026-149608`.
- Requires `phil/access-links` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/calendar-sync` 0.1.5-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-11

### Security

- Requires `phil/poll-bundle` 0.4.3-alpha, released beside this version, which requires Symfony UX 3.9; earlier versions
  are no longer accepted.
- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-01

### Added

- The handler of `SendChosenDate` handles a Mailer transport past the limit of its own `rate_limiter`: it gives the
  notice back and throws a `RecoverableMessageHandlingException` whose delay is the limiter's, also when Mailer's own
  handler of `SendEmailMessage`, left unrouted, has wrapped it, for Messenger to send the mail again once the limiter
  allows it. See [Closing](doc/closing.md#the-mail-and-its-icalendar-file).

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- The schedule `phil_scheduling_poll` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_scheduling_poll` of Symfony 8.2, so that a worker
  that restarts resumes where the last one stopped, sends a missed run once, and runs under the lock
  `scheduler_phil_scheduling_poll` of `lock.factory` when that service exists. The application's own
  `scheduler.schedules.phil_scheduling_poll` passes over these options; the doc says how to share the pool and the lock
  between hosts.

### Removed

- `schedule.cache` and `schedule.lock_factory`, and the matching arguments of `SchedulingPollSchedule`:
  `scheduler.schedules.phil_scheduling_poll` sets the pool and the lock of the schedule. The package no longer requires
  `symfony/lock` and `symfony/cache-contracts`; `symfony/lock` is suggested for the lock.

### Security

- Requires `phil/access-links` 0.2.1-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/calendar-sync` 0.1.3-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-25

### Changed

- The development requirements accept `phil/ux-kit` 0.6, the minor version of its main branch and no earlier one, so
  that the package installs on its own beside that package.

### Fixed

- The compiler pass that removes Messenger handlers runs before the one of
  `symfony/messenger`, which Symfony 8.2 registers in its own bundle at the default priority: the container no
  longer fails to build with a handler locator that names a removed service.

## 0.1.0-alpha - 2026-11-24

### Added

- `SchedulingPolls`: polls of two to a hundred dates, kept in UTC with a time zone to show them, a deadline, a
  description and a place; respondents by name alone, an address, an account and a language optional, invited by the
  organizer or joining from the poll's page, up to `max_respondents`.
- Personal links of `phil/access-links` to the campaign `scheduling-poll:<poll>`: a token kept as its keyed hash,
  opened without side effect, issued again, revoked, opening for `link_lifetime` after the deadline.
- Answers yes, if need be or no, a date left out answered no, written in one conditional `UPDATE` while the respondent
  is not revoked and the poll is open; each respondent's time zone.
- `AvailabilityCount`: the answers counted by the count of choices of `phil/poll`, ordered by the most yes, then the
  most if need be, then the earliest date, ties sharing their place.
- The closing by the organizer on a date, or by the schedule at the deadline on the best date, without a date when
  nobody can come; one conditional write, the closing that wins queuing `AnnounceChosenDate` and dispatching
  `DateChosen` or `ClosedWithoutDate`.
- The mail of the date chosen, through Messenger messages of identifiers only: one `SendChosenDate` per respondent who
  answered, each notice claimed once and given back when the mail fails, in the respondent's language and time zone,
  with `event.ics` written by `phil/calendar-sync`; `RespondentAddresses` for the respondents with an account.
- `SchedulingPollViews`: the respondent's sheet and the organizer's table; the organizer sees the answers before the
  closing when the poll says so, the respondents as its `ResultsVisibility` of `phil/poll-bundle` says.
- The schedule `phil_scheduling_poll`, stateful in a cache pool and locked when a lock factory is there: the polls past
  their deadline closed, the names, addresses and time zones erased `link_lifetime` after the closing.
- `SchedulingPollPrivacy`: the export and the erasure of a person, by account or by address, through the contracts of
  `phil/privacy-bundle`.
- The Doctrine mapping of `phil_scheduling_poll`, `phil_scheduling_poll_slot` and `phil_scheduling_poll_respondent`,
  the stores on Doctrine and in memory, and the tables of the links added to the generated schema.
- The pages of a respondent, `phil_scheduling_poll_join` and `phil_scheduling_poll_answer`, with `no-referrer`,
  `private, no-store` and `noindex`, and an optional CSRF token; the templates `answer`, `join` and `results`, a table
  of radio buttons usable with the keyboard and without JavaScript, drawn with the recipes of the PHIL UX kit, in
  English and in French.
- The Stimulus controllers `timezone`, the dates in the zone the respondent picks, and `chosen`, the DOM event
  `scheduling-poll:chosen` that plays the kit's celebration.
- The configuration `phil_scheduling_poll`: store, links, lifetime, respondents, schedule, mailer, privacy and kit.
- The documentation in `doc/`, one file per topic, indexed by the README.
- The Flex recipe, in `recipe/0.1`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
