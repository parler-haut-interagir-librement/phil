# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/series-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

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
