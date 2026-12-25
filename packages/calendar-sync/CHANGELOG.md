# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/calendar-sync` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.8-alpha.

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- The 10,000 busy periods a calendar gives at most were counted for each `calendar-data` of a CalDAV answer, so an answer
  of many of them filled the memory before the whole was refused. They now share one budget, as the repeated events do
  (audit P-50).
- The document type of a CalDAV answer written in UTF-16 or UTF-32 is refused too: it escaped the check, which looks
  for `<!DOCTYPE` in the bytes, and an entity of 100 KB named 5,000 times gave 500 MB of text.

### Fixed

- A CalDAV answer that gives some events and fails for another (a `503` for one resource of a `207`, a `507` for an
  answer cut short) was read as if it were whole: `refreshBusy()` replaced the window with it, and a busy time looked
  free. The read now throws `ProviderFailed` (`ProviderFailed::partial()`, whose `status` is null) and the store stays
  as it was; `404` and `410` still say that the event no longer exists. A read that used to succeed on such an answer now
  throws an exception `refreshBusy()` already documents.
- A CalDAV answer whose root is not `DAV:multistatus` is refused with `InvalidCalendarData`, instead of read as an empty
  calendar.

## 0.1.7-alpha - 2026-12-22

### Fixed

- A busy period given by a `DURATION`, or by an end in another timezone, lasts the time set around a change of time,
  when the clock runs in a timezone that has one: it was an hour off.

## 0.1.6-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.5-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- Requires `symfony/http-client` and `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-client`
  `CVE-2026-151740` (high), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` and `CVE-2026-149626`; `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-11

### Changed

- Requires `phil/safe-http` 0.3.0-alpha and `phil/url` 0.1.6-alpha, released beside this version; earlier versions are
  no longer accepted.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.3-alpha - 2026-12-01

### Security

- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-24

### Changed

- The tests of an answer of the largest size allowed and of the most busy periods build their input in a fraction of the
  time.
- Requires the latest minor of each dependency (`phil/safe-http` 0.2, `symfony/http-client-contracts` 3.8).

## 0.1.1-alpha - 2026-11-14

### Changed

- `phil/safe-http` 0.2 accepted as well as 0.1.

## 0.1.0-alpha - 2026-11-12

### Added

- `CalendarSync`: the busy periods of a connection read through its adapter, cut to a window, sorted, joined and
  given to the application's store, which is left alone when the read fails; events written into a connection and
  removed from it.
- The values: `BusyPeriod`, `BusyPeriods` and its 10,000 periods at most, `SyncWindow` of 400 days at most,
  `CalendarConnection`, `Credentials` that are never serialised nor dumped, and `OutboundEvent`.
- The ports `Contract\BusySource`, `Contract\CalendarDestination`, `Contract\ConnectionRepository`,
  `Contract\CredentialStore`, `Contract\BusyStore` and `Contract\OutboundEvents`.
- The iCalendar reader: busy periods only, from events — rules by `phil/recurrence`, added, removed and changed
  occurrences, cancelled and transparent events left out, tentative ones said so — and from free/busy times; zones by
  IANA or Windows name; bounded in bytes, components, depth, line length, repeated events (1,000, shared by the
  texts of one answer), dates and periods; a fuzz target.
- The iCalendar writer, for the events stored on a CalDAV server.
- The adapter `ics`: a published feed, read by `phil/safe-http`.
- The adapter `caldav`: the `free-busy-query` report, a `calendar-query` for the times of the events when the server
  does not offer it, events written under a hashed name; no private network, no redirect, no document type.
- The adapter `google`: `freeBusy`, events replaced or inserted under an identifier derived from theirs.
- The adapter `microsoft`: the calendar view in UTC, 20 pages at most, events found again by an extended property.
- The messages `RefreshBusyTimes` and `SyncEvent`, identifiers only, and their handlers.
- No proxy for any adapter, not even one of the environment's.
- Failures that name the adapter and the status, never an address, a token or a body.
- The package's files: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
