# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/rate-limit` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `StrictCacheStorage`, a storage of `symfony/rate-limiter` over a PSR-6 pool that throws `StoreUnavailable`, a
  `RuntimeException`, when the pool did not save or delete a count. The pools of `symfony/cache` catch the errors of their
  server and answer `false`, which Symfony's `CacheStorage` ignores: with Redis down, a limit then lets every request
  through. `StoreLocality` finds it as local as its pool.

## 0.1.3-alpha - 2026-12-18

### Security

- Refuses `symfony/cache` before 8.2.2 when installed: the package runs it when the application has it, and the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/cache` `CVE-2026-149635` (high) and `CVE-2026-149637` (high).

## 0.1.2-alpha - 2026-11-29

### Added

- `StoreLocality` reads a `RateLimiterBuilder`: the framework's `limiter_builder`, or one defined by hand, its storage
  given by position or by name, is as local as that storage, which every factory it creates at runtime shares. A
  bundle that builds its limiters with the builder hands `limiter_builder` to `RateLimitGuard::watch()`.
- `StoreLocality::BUILDER`, the framework's builder.
- The documentation of the limiters built at runtime: what the guard sees of them, and what it cannot see.

## 0.1.1-alpha - 2026-11-17

### Added

- `StoreLocality` reads a rate limiter factory: a `RateLimiterFactory` defined by hand, its storage given by position
  or by name, and a limiter of the framework's configuration, `limiter.<name>`, a child of the abstract `limiter`, are
  as local as their storage. A bundle given the id of a limiter can hand it to `RateLimitGuard::watch()`.
- `StoreLocality::LIMITER`, the abstract service of the framework's limiters.

## 0.1.0-alpha - 2026-11-12

### Added

- `RateLimitGuard`, the compiler pass that fails the container build on a rate limit that would not limit:
  `requireComponent()` refuses one enabled without `symfony/rate-limiter`, `watch()` notes each cache pool or storage
  by the configuration path that names it, with `single_server` and the option that turns the limit off, and the pass
  refuses in the `prod` environment a store local to each server; every bundle shares one hidden parameter, checked
  once.
- `StoreLocality`: a pool on the filesystem, APCu, array or system adapter of `symfony/cache`, by parent or class, the
  `InMemoryStorage` of `symfony/rate-limiter` and a `CacheStorage` given such a pool are local; aliases and parents are
  followed, at most 32 services, and a loop is left to the container.
- The documentation in `doc/`, one file per topic, indexed by the README, and its French mirror.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
