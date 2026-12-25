# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/calendar-import` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

**To do when upgrading**: make your `SourceStateStore` keep `SourceState::$version` and return whether it saved, as
[Extension points](doc/extension-points.md#keeping-the-state-of-a-source) shows; the states already kept are at 0.

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- **Break.** Of two refreshes of a source at the same moment, the slower one replaced the snapshot of the faster one with
  an older read, and both announced the same changes, which an application wrote twice. `SourceState` has a `version`,
  and `SourceStateStore::save()` returns a `bool`: it writes only over the version the state was made from. The refresh
  that finds another one saved first gives an `ImportOutcome` that is `superseded`, without a change or a draft, with the
  state kept.
- Every line of a text was read before a bound on what it holds applied: 1 MB of short lines took 75 MB of memory. Lines
  are now read one at a time, and `ReaderLimits` gains `lines`, 200,000 by default and 5,000,000 at most, named by
  `Limit::Lines`. An application that raised `events` raises `lines` with it. The first error of a text is now the first
  one in its order, whether a bound or a mistake (audit P-33).
- A `TZID` the reader does not know was looked up again at each event that names it, once for each of its segments, up to
  255 of them. It is now looked up once, and only its last three segments are tried, as many as the longest IANA name
  has (audit P-78).

## 0.2.3-alpha - 2026-12-22

### Fixed

- A `DURATION` in hours, minutes or seconds and the interval of a refresh last the time set around a change of time,
  when the clock runs in a timezone that has one: it was an hour off.

## 0.2.2-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-15

### Added

- `IcsUrlSource::create()` takes `resolve`, fixed addresses for host names, which `SafeHttpClient` still checks
  against the private networks.

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

### Security

- Requires `phil/safe-http` 0.5.0-alpha, released beside this version with its security fixes (credentials kept on the
  first origin across redirects, host lookup bounded by the timeout); earlier versions are no longer accepted. A host
  that resolves to no address now fails as unreachable rather than refused.

## 0.1.4-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.3-alpha - 2026-12-08

### Changed

- Requires `phil/safe-http` 0.3.0-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- A failure of `IcsUrlSource` names the feed by the origin of its address alone, `/…` standing for its path, query and
  fragment, where it kept the path: a private Google Calendar feed holds an e-mail address and a token there, which
  the state of a source kept as the failure's message. Requires `phil/url` 0.1.6-alpha; earlier versions are no longer
  accepted.

## 0.1.2-alpha - 2026-12-01

### Security

- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-29

### Security

- The messages of `SourceUnavailable` from `IcsUrlSource`, which the state keeps as the failure's message, name the
  feed by its address without its query and fragment (`?…`): the secret of a private feed no longer reaches the state,
  a log or a screen of failures.

## 0.1.0-alpha - 2026-11-27

### Added

- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- `ICalendarReader`: the events of an iCalendar text (RFC 5545), read strictly and within `ReaderLimits` (bytes,
  events, bytes of an unfolded line, depth, components), a text past a bound refused with `LimitExceeded` naming it;
  lines unfolded, parameters decoded (RFC 6868), texts unescaped and kept as plain text; `UID`, `SEQUENCE`,
  `LAST-MODIFIED`, `DTSTAMP`, `DTSTART`, `DTEND`, `DURATION`, `SUMMARY`, `DESCRIPTION`, `LOCATION`, `URL` through
  `phil/url`, `STATUS`, `CATEGORIES`, `RRULE`, `RDATE` and `EXDATE` through `phil/recurrence`, `RECURRENCE-ID`; zones
  by IANA name, Windows name or a simple `VTIMEZONE`; an event that cannot be read refused alone with its
  `Rejection`; duplicates of a UID resolved to the newest; private and confidential events refused.
- `EventSource`, the port of a source, and `IcsUrlSource`, a feed read by its address through `phil/safe-http`
  (`webcal://` read as `https://`, no private network, redirects bounded, conditional reads by `ETag` and
  `Last-Modified`), with `CalendarSource`, `FetchValidators`, `Fetched`, `FailureKind` and `SourceUnavailable`.
- `SourceEvent` and `EventVersion` (`SEQUENCE`, `LAST-MODIFIED`, fingerprints of the content and of each field),
  `Snapshot` and `SnapshotDiff` (added, changed with their `ChangeReason`, removed), written and read back as arrays.
- `EditorOverride` and the `OverrideStore` port: fields replaced and events hidden, applied at every read, a change of
  a replaced field reported.
- `CalendarImporter`, `ImportOutcome`, `Change` and `ImportedDraft`: a refresh that keeps the last snapshot when the
  source fails, dates the failure, keeps the last version of an event refused this time, and gives drafts marked with
  their source, key and UID; `refreshDue()` with `RefreshPolicy` (interval, doubled retries, longest retry).
- The `SourceStateStore` port; nothing is kept between two requests.
- The fuzz target `ics-reader`, and the benchmark `ICalendarReaderBench`.
- The documentation in `doc/`, one file per topic, indexed by the README: reading iCalendar, sources, refreshing a
  source, extension points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
