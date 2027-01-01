# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/status-page-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Changed

- The development requirements accept `phil/monitoring-bundle` 0.7, the minor version its main branch opens, as well
  as 0.6.

## 0.3.0-alpha - 2026-12-26

### Changed

- **Break.** The bundle requires `phil/ux-kit-bundle` 0.11, whose bundle is to be registered, and names the recipes with
  its `phil_ux_kit()`. The option `phil_status_page.kit_subdirectory`, the class `KitComponents` and
  `phil_status_kit()` are gone: write `phil_ux_kit.components.subdirectory` in place of the option, and
  `phil_ux_kit()` in place of `phil_status_kit()` in a template that replaces one of the bundle.
- The recipes the templates call are declared in `composer.json`: the kit logs those the application has not installed,
  with the commands that install them.
- The styles of a snapshot saved without a stylesheet find the cards by their `data-slot`, which every version of the
  Card recipe writes: `phil/ux-kit-bundle` 0.11 no longer writes `isCard` nor `isCardTitle`.
- The development requirements accept `phil/monitoring-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

## 0.2.0-alpha - 2026-12-22

### Changed

- The development requirements take `phil/monitoring-bundle` 0.5, the minor version published on 2026-12-18, and no
  earlier one.
- The test kernel draws with the UX kit of its own checkout: it read the one of the main checkout first, so that the
  tests run in a worktree proved another version of the kit.

### Removed

- The Shadcn kit is no longer offered for the recipes of the page: `phil/ux-kit-shadcn` is abandoned, and the page
  draws with `phil/ux-kit-bundle` only.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.6-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.

## 0.1.5-alpha - 2026-12-16

### Changed

- Accepts `phil/monitoring-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation` and `symfony/routing` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`.

## 0.1.4-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-01

### Changed

- The schedule `phil_status_page` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_status_page` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock
  `scheduler_phil_status_page` of `lock.factory` when that service exists. The application's own
  `scheduler.schedules.phil_status_page` passes over these options; the doc says how to share the pool and the lock
  between hosts.

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- A test of the stores uses a stub instead of a mock that expects nothing, which PHPUnit reports.
- Requires the latest minor of each dependency (`twig/twig` 3.31, `symfony/ux-twig-component` 3.8), and of each
  development requirement (`league/flysystem` 3.36, `league/flysystem-memory` 3.31, `phil/ux-kit` 0.5,
  `symfony/cache-contracts` 3.8).

## 0.1.0-alpha - 2026-11-13

### Added

- `PhilStatusPageBundle` and its configuration `phil_status_page`: title, source, components, records, history, cache,
  layout, kit subdirectory and snapshot.
- The domain: `ComponentStatus` and its order, `IncidentState`, `Component`, `Incident` with its updates,
  `ScheduledMaintenance`, `StatusPage`, and `InvalidStatusRecord` and `UnknownSnapshotTarget` under
  `StatusPageException`.
- `StatusPageBuilder`, which puts the page together at the clock's present from a source of states and a store of
  records.
- The sources of states: `DeclaredStatuses`, and `MonitoringStatuses`, which reads the checks, tasks and maintenance
  mode of `phil/monitoring-bundle`, detected by `MonitoringPass`, and keeps the states in a cache pool.
- `RecordsReader` and the stores of records: `ConfiguredRecords` and `JsonFileRecords`, with the fuzz target
  `status-records`.
- The page at `/status`, its JSON at `/status.json` and its Atom feed at `/status.atom`, served by
  `StatusPageController` without script, cookie nor session; `JsonDocument`, `AtomFeed` and `TwigPageRenderer`.
- The templates, drawn with the Card and Badge recipes of the PHIL UX kit, the Twig functions `phil_status_kit()` and
  `phil_status_variant()`, and the translations in English and French.
- The snapshot — `index.html`, `status.json`, `feed.atom` — written by `SnapshotPush` and given to the targets through
  `SnapshotPublisher`: `DirectoryPublisher`, `FlysystemPublisher`, or a publisher of the application.
- `phil:status-page:push`, the message `PushStatusSnapshot` and its handler, and the schedule `phil_status_page`.
- The Flex recipe, under `recipe/`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
