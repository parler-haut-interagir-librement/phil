# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/trust-levels-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.4-alpha.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

## 0.1.3-alpha - 2026-12-29

### Security

- Refuses `phil/moderation-bundle` before 0.6.0-alpha when installed, where MySQL let a member out of the sandbox with
  another; earlier versions are no longer accepted.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

## 0.1.2-alpha - 2026-12-26

### Changed

- The development requirements take `phil/moderation-bundle` 0.5, the minor version its main branch opens, and no
  earlier one.
- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.1.1-alpha - 2026-12-11

### Changed

- The schedule `phil_trust_levels` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_trust_levels` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, runs a missed evaluation once, and runs under the lock
  `scheduler_phil_trust_levels` of `lock.factory` when that service exists. The application's own
  `scheduler.schedules.phil_trust_levels` passes over these options; the doc says how to share the pool and the lock
  between hosts.

## 0.1.0-alpha - 2026-12-08

### Added

- `PhilTrustLevelsBundle` and its configuration `phil_trust_levels`: the ladder in the format of `TrustLadder::fromArray()`,
  or the default ladder, checked when the container is built; the store, the connection and the table prefix; the
  activity source, the batch and the schedule of the evaluations; the lock factory and its lifetime; the key and the
  privilege of the pseudonyms; the trusted hiders of the moderation and their privilege.
- `TrustLadder`, `TrustLevels` and, with a key, `Pseudonyms` of `phil/trust-levels` as public services, on the Symfony
  clock and event dispatcher.
- `DbalTrustStore` and `DbalPseudonymStore`: each member's level and each pseudonym's wearer in two Doctrine DBAL tables
  under a prefix, instants in UTC, keys compared byte by byte on MySQL and MariaDB, a save that survives a concurrent
  insert, a first pseudonym record that stays, rows the bundle did not write refused with `StoredTrustUnreadable`.
- `TrustTables` and `TrustSchemaListener`: the tables described once and added to the schema the ORM generates for their
  connection.
- `ActivitySourceInterface`, the port that gives a member's activity and lists the members, and `NoActivitySource`, its
  default.
- `Evaluations`: one member or every member page by page, with a run that cannot loop on a source ignoring its cursor
  and skips the members the library refuses; grants, restrictions and releases; every change under the member's lock.
- `MemberLocksInterface`, with `SymfonyMemberLocks` — one lock of symfony/lock per member, named by a hash — and
  `NoMemberLocks` when the lock factory is missing.
- The messages `EvaluateMember` and `EvaluateAllMembers`, carrying identifiers only, and their handlers: one message per
  member on the bus, or every evaluation in place without one.
- The schedule `phil_trust_levels` of symfony/scheduler and the command `phil:trust-levels:evaluate`.
- `TrustLevelsTrustedHiders`: the members whose level opens `hide_content` hide a content in phil/moderation-bundle,
  which the compiler pass points at them unless the application set its own service.
- `TrustLevelsPrivacy`, with phil/privacy-bundle and the Doctrine store: the module `trust_levels` exports a member's
  level, grace and pin without who set it, the pins they set without the members pinned, and their pseudonyms; its
  erasure, under the member's lock and idempotent, deletes the row and the pseudonyms and makes the pins the member set
  name `[erased]`. `DbalTrustStore::pinsSetBy()`, `forget()` and `ERASED`, `DbalPseudonymStore::of()` and `forget()`.
- `TrustChangeNotifier`, with phil/notifications-bundle: `trust_levels.raised` and `trust_levels.lowered`, declared to
  the notifications, about the level reached, with identifiers only — the levels, the reason, the privileges opened or
  closed —, never the moderator nor their reason. The options `privacy.enabled` and `notifications.enabled`.
- Each `INSERT` of the stores in a save point, so that a refused one leaves the application's transaction alive on
  PostgreSQL.
- The Flex recipe `recipe/0.1`: the bundle registered, its configuration with the schedule on, and the key of the
  pseudonyms read from `TRUST_PSEUDONYMS_KEY`.
- The integration suite on MySQL 8.4 and PostgreSQL 17: instants, a save that changes nothing, keys apart by case and
  accent, the binary collation on MySQL, a pseudonym recorded twice inside a transaction, a member exported and erased.
- The documentation in `doc/`: installation, configuration, evaluations, storage, moderation and other packages,
  extension points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
- A benchmark of the trusted hiders, of an evaluation and of a run over 1,000 members on SQLite.
