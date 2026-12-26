# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/resource-permissions` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- `RelationWriter::replace()` and `Contract\TupleStore::replace()` clear relations of one object, whole or for some
  types of subjects, then write, whatever the caller read before: of two simultaneous replacements, the last alone
  remains, on every database and even for an object without a tuple.

### Changed

- **Break.** `Contract\TupleStore` gains `replace()`, which a store of the application implements. The table does not
  change. See [Upgrading to 0.3](doc/storage.md#upgrading-to-03).
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- **Break.** `RelationChecker` grants through a tuple, and follows it, only when the `direct()` being evaluated names the
  type of its subject. A tuple written under an earlier model kept giving access after `member:*`, `group#member` or a
  kind of `parent` was taken out of it, while `objects()` no longer showed the object; and in a relation of several
  `direct()`, one granted by the tuples of another, so that an `exclusion()` or an `intersection()` could be bypassed. A
  tuple no longer accepted on a subtracted relation stops counting as well.
- An object whose check goes past the budget is left out of `objects()`, whose list is then incomplete, instead of
  failing it: someone who shared one document with hundreds of groups emptied the list of the members it was shared with.
- `TreePermissions::move()` replaces every parent, in one step: two simultaneous moves left a node under both parents,
  and a node with more than ten kept some, so that `fromRelated()` still gave access through a folder it had left.

## 0.2.1-alpha - 2026-12-15

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6).

### Security

- A tuple no longer authorises another resource whose identifier differs by trailing spaces or, on a table left under
  a collation that folds case, by case: `utf8mb4_bin` pads with spaces, so that on MySQL and MariaDB a grant on
  `doc:1 ` gave access to `doc:1`, and a partition `tenant ` read the tuples of `tenant` (audit P-5). The identifiers
  take `utf8mb4_0900_bin` on MySQL 8 and `utf8mb4_nopad_bin` on MariaDB; every read of `DbalTupleStore` keeps only the
  rows whose partition and identifiers are the ones asked for, byte for byte; and `RelationChecker` never follows nor
  grants through a tuple the store hands out for another object or relation. Run `doctrine:migrations:diff`, or
  `schemaUpdate()`: see [Upgrading from 0.2](doc/storage.md#upgrading-from-02).

## 0.2.0-alpha - 2026-11-17

The tuples are partitioned, and the table changes. See
[Upgrading from 0.1](doc/partitions.md#upgrading-from-01).

### Added

- `Contract\TupleScope`, the partition the current unit of work reads and writes; `SinglePartition`, every tuple in the
  default partition, and `FixedPartition`, every tuple in one named partition; `Partition`, the rule of a name — empty
  for the default partition, or 1 to 128 bytes of UTF-8 without control characters.
- `Exception\UnscopedTuples`: a scope without a partition while one is required fails the call before any read or
  write.
- `DbalTupleStore::schemaUpdate()`: the statements that create the table, bring an older one to this version, or
  nothing when it is current.
- The documentation of partitions, failing closed and the upgrade from 0.1; tests of two tenants with the same
  identifiers, and of the upgrade, on SQLite, MySQL 8.4 and PostgreSQL 17.

### Changed

- `DbalTupleStore` and `InMemoryTupleStore` take a `TupleScope`, `SinglePartition` by default, and every call reads,
  writes, forgets and purges in its partition alone. `purgeExpired()` purges the partition of the call.
- The table of `DbalTupleStore` has a `scope` column, `VARCHAR(128)` whose default is the default partition, first in
  the primary key and in the indexes `<table>_subject` and `<table>_expires_at`; on MySQL and MariaDB the names of
  kinds and relations take the `ascii` character set and `ascii_bin`, so that the key stays within 3,072 bytes.

### Security

- A tuple no longer authorises another tenant's resource of the same name: with identifiers local to a tenant, the
  tuples of every tenant shared one table and one key, and a check of one tenant read the tuples of all.

## 0.1.0-alpha - 2026-11-13

### Added

- `Subject`: one object, every object of a kind (`member:*`) or a subject set (`group:staff#member`), read back from
  its text.
- `RelationTuple`: a subject holds a relation on an object, with an optional expiry to the second; `RelationName`, the
  rule of a relation's name.
- The model: `Model`, `TypeDefinition` and `Rewrite` — direct relations with their accepted subject types, computed
  relations, relations read on related objects, union, intersection and exclusion —, checked when built.
- `RelationChecker`, behind `Contract\RelationCheck`: `check()`, `explain()` with the chain of tuples, and `objects()`
  listing the objects of a kind for a subject, gathered backwards then checked, ordered and limited.
- `Budget`: the depth, reads, fan-out and candidates of a walk; `TraversalBudgetExceeded` past them. Cycles are cut,
  a no found under a cut is never reused, an exclusion whose subtracted side met a cycle refuses.
- `RelationWriter`: tuples checked against the model, written or deleted at once, at most 1,000 per update; `forget()`.
- `Tree\TreePermissions`: entries per node and action for a role or everyone else, inherited down a tree of `parent`
  tuples, the nearest node then the roles then a denial winning; `move()`, `allow()`, `deny()`, `clear()`,
  `entries()`, `decide()`, and `InvalidTree` for two parents or a cycle.
- `Contract\TupleStore`, `InMemoryTupleStore`, and `Dbal\DbalTupleStore` on one table indexed by object and by
  subject, byte-by-byte collation on MySQL and PostgreSQL, expiry read by the clock, `purgeExpired()`, with
  `Dbal\TupleSchemaListener`; tested on MySQL 8.4 and PostgreSQL 17.
- The exceptions `InvalidRelation`, `UnknownRelation`, `TraversalBudgetExceeded` and `InvalidTree`, under
  `ResourcePermissionsException`.
- A fuzz target of the checker, `relation-checker`, and a benchmark of a check and a listing.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
