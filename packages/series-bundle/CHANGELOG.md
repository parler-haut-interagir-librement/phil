# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/series-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

## 0.3.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; it stops if two of them differ by final spaces only. See
[Upgrading from 0.2](doc/installation.md#upgrading-from-02). On PostgreSQL, there is nothing to run.

### Changed

- The development requirements accept `phil/follow-bundle` 0.3, the minor version its main branch opens, as well as
  0.2.5.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- `doctrine/dbal` moves from the development requirements to the requirements: the listener of the keys reads its
  platforms. The ORM already installs it.
- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/series.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.

### Security

- On MySQL and MariaDB, `ann` no longer has the progress of `Ann`, and erasing one no longer erases the readings and the
  starts of the other; the article `a` is no longer taken for the article `A`: these columns set no collation, so that
  they folded case and accents. `BinaryKeysListener` gives them `utf8mb4_bin`.
- What is of a member is never read nor removed under an identifier that differs by final spaces only, which
  `utf8mb4_bin` ignores: saving a reading or a start for the second of the two throws the
  `UniqueConstraintViolationException` of Doctrine when the first has it.

## 0.2.1-alpha - 2026-12-22

### Changed

- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.
- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.0-alpha - 2026-12-11

### Added

- The Twig templates `@PhilSeries/series.html.twig` and `navigation.html.twig`, with a layout of their own and their
  English and French messages in the `phil_series` domain: the table of contents by season, with the reader's state of
  each entry, a progress bar, the next entry to read and the date a locked entry opens; the links previous and next
  with the place of the entry in its series. The application gives the address of each entry and puts its forms in the
  `series_actions` block.
- `NotifySeriesFollowers`: with phil/follow-bundle registered, an activity `entry.added` published on the series at
  each `EntryAdded`, under the entry's identifier, so that follow-bundle tells each follower once; options
  `followers.enabled` and `followers.subject_type` (`phil_series.series`).
- `SeriesPrivacy`: with phil/privacy-bundle installed, the module `series` of an access or erasure request, the starts
  and readings of the member exported, then deleted.

## 0.1.0-alpha - 2026-12-08

### Added

- Series of targets the application names by a type and an identifier, never read by the bundle; the dependency of the
  skeleton on phil/content-bundle is gone. `target_types` bounds the types put in series.
- A target once per series, in as many series as wanted, each with its place; the title of an entry kept for the table
  of contents.
- The order said by before and after, never by a number: places from 1 without a gap, numbered again at each move and
  removal; 10,000 entries per series at most.
- Optional seasons: a series has none, or every entry sits in one; the first season takes the entries already there,
  only an empty season is removed, 100 seasons at most.
- The status of a series, ongoing, paused or finished, and its cadence, an ISO 8601 duration from one hour to 366 days,
  from which the date of the next entry expected.
- The table of contents, with the number of an entry in its season, previous and next, and the series of a target.
- A member's readings, one per target, counted in every series that holds it and refused for a target of no series;
  the state of each entry — read, open, locked —, the next one to read and the share read, rounded down.
- Three ways of opening the entries, on top of the date of each entry: `Open`, `Sequential` after the one before is
  read, and `Drip`, n − 1 intervals after the member started; intervals from one hour to 366 days, added on the
  calendar.
- `SeriesFinished` when a member reads the last entry of a series they had not read.
- The structured data of schema.org: `CreativeWorkSeries` with `hasPart` and the `isPartOf` of an entry, from addresses
  given as `Uri\WhatWg\Url`.
- The export of a member's starts and readings, and their erasure in one transaction.
- PSR-14 events with identifiers only: `EntryAdded`, `SeriesStatusChanged`, `SeriesFinished`.
- `DoctrineSeriesRepository`, mapped by attributes on five tables, whose transactions are undone by the connection so
  that a refusal leaves the entity manager open, and `InMemorySeriesRepository`, under one contract of tests.
- The configuration `phil_series`, the documentation in `doc/` and a benchmark.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
- Instants kept in UTC: every date column is mapped as `datetime_utc_immutable` and the queries that compare instants
  pass the same type, whatever the time zone of the PHP process.
