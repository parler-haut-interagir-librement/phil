# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/backup-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Security

- Requires `phil/backup` 0.4.0-alpha, its latest security release; earlier versions are no longer accepted.
- `max_media_entries`, 1,000,000 by default, is the most files and directories a media archive holds: one over it is
  neither written, verified nor restored. Raise it for more media files than that.
- **Break.** `require_set_manifest`, true by default: `phil:backup:restore` and `phil:backup:verify` refuse an encrypted
  backup without the manifest of its set, written before phil/backup 0.3. Set it to false while the rotation still keeps
  such backups.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `phil/backup` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-11

### Added

- `phil:backup:create` and `phil:backup:verify` say how many of the media files inventoried the archive holds,
  "1283 of 1284 inventoried file(s)", and name each file removed while the archive was written, which the backup does
  not hold. The test of an archive written before manifests says it cannot tell which files were removed.
- They also name each media directory removed while the archive was written, between the listing of its parent and
  its own, which the backup does not hold with its files; they name the first ten paths removed and count the rest,
  "And 2 more removed while the archive was written.", so that a tree removed during the backup does not flood the
  output.
- `require_media_manifest`, false by default: true, `phil:backup:restore` and `phil:backup:verify` refuse a media
  archive written before manifests, by phil/backup 0.1, which cannot show that no file was replaced or removed.

### Changed

- Requires `phil/backup` 0.2.0-alpha, whose media archive carries its manifest and notes the files removed while it is
  written; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-08

### Security

- Requires `phil/backup` 0.1.6-alpha, whose `BackupDirectory::publish()` no longer lets two backups of one name
  overwrite each other; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-01

### Changed

- `phil:backup:create` and `phil:backup:restore` date the new set by the `clock` service when it exists, and by the
  global clock of `symfony/clock`, `Clock::get()`, otherwise, as `phil:backup:monitor` does: `CreateBackupCommand` and
  `RestoreBackupCommand` take the clock as their last argument, and `ClockSensitiveTrait::mockTime()` freezes all three
  in a test. Requires `symfony/clock` 8.2.

### Security

- Requires `phil/backup` 0.1.5-alpha, which writes a backup unreadable by the other users of the machine from its first
  byte and restores no file they can rewrite; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-24

### Added

- `BackupLock`, one exclusive lock per backup directory over Symfony Lock, held by `phil:backup:create` (the backup
  and the rotation after it), `phil:backup:restore` (the copy taken first, the restore and the removal of the older
  copies) and `phil:backup:verify`: a command that finds it taken fails at once and changes nothing, so a rotation
  never removes a set another command is writing or testing. Configured under `lock` — `enabled`, `factory` (a flock
  store in the system temporary directory by default), `ttl` —; the bundle requires `symfony/lock`.
- `phil:backup:monitor`: whether the most recent backup without a label was taken less than `monitor.max_age_hours`
  hours ago, 26 by default, or `--max-age`; it exits with `1` when it was not, for the monitoring to read.
- The [commands guide](doc/commands.md#how-long-a-copy-labelled-anonymized-is-kept) says that a copy labelled
  `anonymized` still holds personal information, and how to give it a retention period.

### Changed

- The tests check that a stopped process has ended with `kill -0`, without `ps`, which some containers do not install.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `symfony/event-dispatcher-contracts` 3.8).

## 0.1.1-alpha - 2026-11-14

### Added

- `warn_after` (default 3600 seconds, null or 0 never): a client tool still running after it is logged as a warning
  on the `backup` channel, once, and announced by the `BackupToolRunningLong` event — its tool name, process id and
  the threshold, identifiers only — so that monitoring can tell a slow backup from a stuck one.
- `grace_period` (default 10 seconds): how long a client tool past its `timeout` is given to stop after SIGTERM
  before it is sent SIGKILL.
- `ProcessCommandRunner` takes the warning threshold, the grace period, an optional PSR-3 logger and an optional
  event dispatcher after its existing arguments.

### Changed

- A client tool past its `timeout` is sent SIGTERM, then SIGKILL after the grace period, and the backup fails with
  a `BackupFailed` naming the tool and the limit, instead of Symfony Process's `ProcessTimedOutException` after an
  immediate SIGKILL. `timeout: 0` still means no limit; a negative `timeout`, `warn_after` or `grace_period` fails
  the container build.

## 0.1.0-alpha - 2026-11-11

### Added

- `DatabaseClients`: the `phil/backup` client of a Doctrine DBAL connection — SQLite, MySQL, MariaDB or
  PostgreSQL — given its parameters, without connecting; an in-memory SQLite database or another platform refused.
- `ProcessCommandRunner`: the client tools found on the `PATH` or where the configuration says, run with Symfony
  Process without a shell, with an optional time limit, their output given back.
- `PhilBackupBundle`: the keys `connection`, `directory`, `binaries`, `timeout`, `key`, `allow_unencrypted`,
  `media`, `rotation`, `restore` and `verify`; a configuration without a key refused unless `allow_unencrypted` is
  true; `Backups` over the client, the directory, the cipher when a key is given, the media
  archive and the rotation when one is set, and the `RestoreGuard`; with a key, backups in clear refused on restore
  and verification unless `allow_unencrypted` is true; a bad media name fails the build.
- `phil:backup:create` (`--label`, `--no-media`, `--no-rotate`): a new set, then the expired ones removed.
- `phil:backup:restore` (`--confirm`, `--database`, `--no-media`, `--prune`): refused in production unless
  `PHIL_BACKUP_ALLOW_PRODUCTION_RESTORE` names the database, without `--confirm`, or without the database's name
  typed again, asked for on an interactive console; the current content backed up as `before-restore` first, the
  latest `restore.keep_before_restore` of these kept once the restore succeeds; the media files the set does not
  hold removed with `--prune`.
- `phil:backup:verify`: the restore test, into a temporary SQLite file or the scratch database of
  `verify.database`, with the media archive read whole.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
