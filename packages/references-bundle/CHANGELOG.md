# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/references-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

The usage table gains a column: see
[Upgrading from 0.2](doc/installation.md#upgrading-from-02).

### Added

- `ReferenceStrength`: a `Link` and a `Usage` are strong, the default, or weak. Only strong references refuse the
  deletion of their target. `phil_reference_usage` keeps the strength in its column `strength`.
- `doctrine/event-manager` 2.1 is a declared dependency; Doctrine ORM already installed it.
- `phil:references:check` marks a broken weak link `(weak)`.

### Changed

- `phil:references:check` fails only when a strong link is broken.
- `ReferenceTrackingListener` takes a `StoredSources` as its second argument, before `$blockDeletion`; the bundle gives
  it `FreshStoredSources`. An updated source costs one more read.
- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6), and of each development
  requirement (`doctrine/doctrine-bundle` 3.4, `doctrine/persistence` 4.2).

### Fixed

- A source saved from a stale copy no longer loses the usages someone else added since it was read, nor brings back
  those removed: an updated source is collected as the database holds it, where the image of a page could be deleted
  while the page still showed it.

## 0.2.0-alpha - 2026-11-18

Kinds, identifiers and fields of the usage table compare byte by byte on MySQL and
MariaDB. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Changed

- `UsageTable::configure()` takes the platform of the connection as its second argument, and the schema listener gives
  it: on MySQL and MariaDB, `usage_key`, `source_kind`, `source_id`, `field`, `target_kind` and `target_id` of
  `phil_reference_usage` take the `utf8mb4` character set and the `utf8mb4_bin` collation. PostgreSQL and SQLite keep
  their default, which compares bytes already.

### Fixed

- Under the default case-insensitive collation of MySQL and MariaDB, refreshing the usages of the source `Doc-A` read
  those of `doc-a` and deleted them, and the usages of the target `doc-a` were listed for `Doc-A`.

## 0.1.0-alpha - 2026-11-11

### Added

- `Usage`, the exceptions `ReferencesException`, `InvalidReference` and `StillReferenced`, and the port
  `UsageRepository`, whose `usagesOfAll()` reads the usages of many targets at once. Resources are
  `ResourceReference`s of `phil/resource`, a dependency, whose `InvalidResource` a malformed reference throws.
- `References`, with `forgetSource()`; `ReferenceCollector`, `ReferenceTarget` and `Link`.
- `DbalUsageRepository`, which writes only the usages that changed and reads the usages of many targets by chunks of
  500 per kind; `UsageTable`, keyed by a SHA-256 of its five columns so that every key fits MySQL's limit, with
  indexes on the target and the source; `UsageSchemaListener`.
- `PhilReferencesBundle`, extension alias `phil_references`, keys `connection`, `track_entities` and
  `block_deletion`.
- `ReferenceTrackingListener`, which reads a deleted source's reference before the flush, notes what a flush will do
  per entity manager, and forgets it when the flush fails, the entity manager is cleared or the container is reset.
- `CheckReferencesCommand`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
