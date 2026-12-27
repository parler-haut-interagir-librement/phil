# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/outbox-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

**When upgrading**: nothing to run on MySQL or PostgreSQL, where the indexes are already there under the same names. If
a migration that dropped them ran on MySQL, remove the duplicates written since, then the next diff adds them back. On
SQLite, the next diff writes one migration that rebuilds the table with its rows; until it runs, the former
constraints still refuse the duplicates.

### Fixed

- `doctrine:migrations:diff` no longer writes a migration that drops the unique indexes that keep a record from being
  written twice, `phil_outbox_id` and `phil_outbox_idempotency`: every diff after the first did, and that migration
  removed them on MySQL and failed on PostgreSQL. The table now declares them as unique indexes, which is how Doctrine
  reads them back.

## 0.3.0-alpha - 2026-12-18

### Added

- `phil:outbox:dead:show --format=json` writes the counts by state and the dead records — identifier, type, attempts,
  death — without payload, keys or error; refused with an identifier.
- A Symfony AI Mate extension, through `extra.ai-mate` of `composer.json`: the tool `phil-outbox-state` gives a coding
  agent that document, run by the application's console. `symfony/ai-mate` is suggested, 1.0 beta or later. See
  `doc/console.md`.

## 0.2.2-alpha - 2026-12-08

### Changed

- The `id` column of the outbox table holds 36 bytes instead of 32: `phil/outbox` 0.3.1
  identifies a record by a UUID v7. A migration widens the column of an existing table; the rows already there keep
  their 32 hexadecimal digits, which `phil/outbox` still reads.

## 0.2.1-alpha - 2026-12-01

### Changed

- Requires `phil/outbox` 0.3, the minor version published on 2026-12-01, and no earlier one.
- The schedule `phil_outbox` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_outbox` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock `scheduler_phil_outbox`
  of `lock.factory` when that service exists. The application's own `scheduler.schedules.phil_outbox` passes over these
  options; the doc says how to share the pool and the lock between hosts.

## 0.2.0-alpha - 2026-11-24

On phil/outbox 0.2.0-alpha: skipped records and the grace of unknown types.

To update: the table keeps its columns; `state` takes the value `skipped`, which fits its 16 bytes, so no migration
is needed. Set `relay.unknown_type_grace: 0` to keep burying the records of an unknown type at once. A script that
reads the output of `phil:outbox:relay` or `phil:outbox:dead:show` finds the skipped records counted there.

### Added

- The Flex recipe in `recipe/0.2`, whose configuration names `relay.unknown_type_grace`; `recipe/0.1` keeps serving
  the versions 0.1.
- `DbalOutboxStore::markSkipped()`: a record whose state was erased is settled as `skipped`, lets the later records of
  its ordering key go, and is purged with the delivered records.
- `relay.unknown_type_grace`, 3,600 seconds by default, from 0 to 604,800: how long after it happened a record of a
  type no codec rebuilds is tried again before it is dead.
- The skipped records in the summary of `phil:outbox:relay` and in the counts of `phil:outbox:dead:show`.

### Changed

- Requires phil/outbox 0.2.0-alpha, for `OutboxRecord::OWN_EXCEPTIONS`, `RecordState::Skipped` and the grace of
  unknown types.
- `phil:outbox:purge` removes the skipped records with the delivered ones.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6), and of each development requirement
  (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4).

## 0.1.1-alpha - 2026-11-20

### Added

- `phil:outbox:errors:clear` and `DbalOutboxStore::clearErrorMessages()`: the messages removed from the errors
  already kept, their class left, the errors of the outbox's own exceptions untouched.

### Changed

- Requires phil/outbox 0.1.1-alpha, for `OutboxRecord::OWN_EXCEPTIONS`.

### Security

- Privacy: the errors written before phil/outbox 0.1.1-alpha keep the message of any exception, such as a mail
  server's refusal quoting an address, shown by `phil:outbox:dead:show`. Run `phil:outbox:errors:clear` once after
  the update.

## 0.1.0-alpha - 2026-11-17

### Added

- `DbalOutboxStore`: the records of phil/outbox in one table of the application's DBAL connection, added in the
  caller's transaction, an idempotency key kept without aborting it, a claim that leases its records in one `UPDATE`;
  tested on SQLite, MySQL 8.4 and PostgreSQL 17.
- `OutboxTable`, `OutboxSchemaListener` and `phil:outbox:schema`: the table, its keys compared byte by byte, added to
  the schema the ORM generates or created by the command.
- The configuration `phil_outbox`: the store, the connection, the table, the clock, the dispatcher, the generic event
  types, the relay's batch, lease, attempts, delays and lock, and the retention.
- The codecs of the outbox registered by the tag `phil_outbox.codec`, autoconfigured on `EventCodec`.
- `RelayRunner` and `phil:outbox:relay`: bounded batches, `--limit`, `--stop-when-empty`, `--time-limit`, `--sleep`, a
  lock for one run at a time, and SIGINT and SIGTERM that end a run after its batch.
- `phil:outbox:dead:show`, `phil:outbox:dead:retry`, `phil:outbox:dead:remove` and `phil:outbox:purge`.
- The scheduled trigger: the schedule `phil_outbox`, its message `RelayOutbox` and `RelayOutboxHandler`.
- `MessengerDispatcher`: the events of the outbox relayed to a Messenger bus.
- The Flex recipe in `recipe/0.1`.
- A benchmark of a relay batch on the DBAL store.
- The documentation in `doc/`: installation, configuration, console, workers and Messenger.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
