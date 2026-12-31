# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/migration` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `PendingAnnouncements`, where the announcements of a failed run wait, and `DbalPendingAnnouncements`, which keeps them in
  the database that is migrated, in a table that exists only while something waits.
- `Announcements::releases()` gives what each migration announces, and `Release::joining()` makes one release of several.
- The documentation says why a migration that creates, changes or drops a table on MySQL declares that it is not
  transactional ([Changing a table on MySQL](doc/integration.md#changing-a-table-on-mysql)).

### Changed

- `AnnouncingMigrator` takes a `PendingAnnouncements` as its fourth argument, then maybe a logger and the version
  comparator of the application.
- `doctrine/dbal` 4.6 is required.

### Fixed

- A run that fails no longer announces anything. The migrations it leaves in place are announced with those of the next run
  up that succeeds, in one release, in the order of the versions, each once even when it ran again. A migration reverted
  since is no longer announced.

## 0.1.3-alpha - 2026-12-31

### Fixed

- A message that a transport refuses no longer loses the next ones of its channel: `Announcer` goes on, and logs one error
  per channel, with how many messages are missing, out of how many, and why.

## 0.1.2-alpha - 2026-12-29

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/dbal` 4.6).
- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- `Release::notesIn()` and `Release::newsIn()` give a region what is written in its language: a channel in `fr_CA` told
  nothing of a note written in `fr` alone. A note written in both keeps its words for the region. A channel silent until
  now starts telling; beside a channel in `fr` on the same transport, it tells the same note a second time.

## 0.1.1-alpha - 2026-11-18

A note that several migrations of a run bring is announced once. See
[What a run announces](doc/reference.md#what-a-run-announces).

### Fixed

- `Release::notesIn()` gives each note once, where it first comes: a note two migrations of the run bring, such as
  `* Libraries updated.` added by a helper of the application, is no longer announced twice. Notes are compared
  without the spaces around them, locale by locale; the other notes keep their order.
- `Release::newsIn()` gives each piece of news once the same way, when its title, its lines, each without the spaces
  around it, and its address are the same.

## 0.1.0-alpha - 2026-11-11

### Added

- `AnnouncingMigration`, the `Announcing` interface and the `Announces` trait: `note()` and `news()` in a migration.
- `Announcements`, kept by migration until the run is over, `Release`, `News`, `InvalidAnnouncement` and
  `AnnouncementsMissing`.
- `Channel` and `Content`: a transport, a locale, the notes or the news, titles numbered with `{counter}`, messages
  cut to a length.
- `Announcer`, `Publisher` and `ChatterPublisher`; a channel that fails is logged and the others are still told.
- `AnnouncingMigrationFactory`, which gives the announcements to every `Announcing` migration.
- `AnnouncingMigrator`, which announces a run once it is over: nothing on a dry run, nor on a failed run that was
  all or nothing; the migrations that stay on a failed run that was not.
- The documentation in `doc/`, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
