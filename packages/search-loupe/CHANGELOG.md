# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/search-loupe` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Changed

- Accepts `phil/search-bundle` 0.6, whose break concerns its Twig component only.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.2.1-alpha - 2026-12-22

### Security

- Requires `phil/search-bundle` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-11

### Added

- A PSR-3 logger, the fourth argument of `LoupeIndex`, hears of an old directory of Loupe's files that cannot be
  deleted after a rebuild or a change of fields: a warning with the directory's path and the index. `psr/log` is now
  required. Without a logger, the directory still stays behind unreported.

- `LoupeIndex::LOCK_TTL` and the fifth argument of `LoupeIndex`, the seconds a lock lives at most in a store whose locks
  expire, one hour by default, so that a process that dies holding it does not block the index for good.

### Changed

- A lock is taken for `LoupeIndex::LOCK_TTL` seconds, or the TTL given, in place of none: with a store whose locks
  expire, such as Redis, the store's own lifetime, 300 seconds for Redis, no longer cuts short the copy of a large index
  into a new directory. The flock file of the default ignores it.

- The alias of the `main` branch is `0.2.x-dev`, the minor version these changes open, so that the packages that
  require 0.2 install beside the main branch.

- Requires `phil/search-bundle` 0.4, whose `InvalidSearch::because()` now carries the `IOException` of a file of
  fields that cannot be written and the exception of a lock that cannot be taken.

## 0.1.4-alpha - 2026-12-08

### Changed

- Writes `phil_search.json` and deletes the directories of Loupe's files through `symfony/filesystem`, now required.
  A file of fields that cannot be written is an `InvalidSearch` carrying Symfony's `IOException`; an old directory that
  cannot be deleted stays behind, unread, rather than undo a rebuild already switched to its new directory.

- Takes the lock of each index through `symfony/lock`, now required, named `LoupeIndex::LOCK_PREFIX` and the SHA-256
  of the index's directory: a flock file in that directory, `sf.phil_search_loupe-` and a hash, in place of
  `phil_search.lock`, which can be deleted once no process of the previous version writes. A `LockFactory` given as
  the third argument of `LoupeIndex` takes its place, its store shared by the processes that write to the directory;
  a store without shared locks takes the exclusive lock for writes too. A lock that cannot be taken is an
  `InvalidSearch` carrying Symfony's exception.

### Security

- A directory of Loupe's files that is a symbolic link is deleted alone, without the files it points to.

## 0.1.3-alpha - 2026-12-01

### Security

- Requires the latest minor of `phil/search-bundle` (0.3): 0.2.0-alpha, without the security fixes of 0.3.0-alpha, is no
  longer accepted. The `SearchIndex` port it implements is the same as in 0.2.

## 0.1.2-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`phil/search-bundle` 0.2).

## 0.1.1-alpha - 2026-11-20

It installs with `phil/search-bundle` 0.2 as well as 0.1. A patch version and not
a minor one: the `SearchIndex` port it implements is the same in both.

### Changed

- `phil/search-bundle` 0.2 is accepted beside 0.1.

## 0.1.0-alpha - 2026-11-12

### Added

- `LoupeIndex`: `phil/search-bundle`'s `SearchIndex` on Loupe, a directory per index or memory, its fields learned
  as documents come and kept in `phil_search.json` with the directory of Loupe's files; the searched fields in the
  order they came, which Loupe ranks by; the file kept in memory, read again when it changed, and widened under a
  lock; a rebuild into a new directory, switched to once complete; on disk, a new field copies the documents into a
  new directory under the lock, as Loupe's own migration of its files fails past a hundred documents; writes under
  the shared lock, never into a directory being copied; index names checked; a query's list of values searched with
  `IN`; facets from Loupe's facet distribution, each facet whose filter is set counted by one more search without it.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
