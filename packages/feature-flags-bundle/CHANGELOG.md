# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/feature-flags-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11.2 when it is installed: the security release of 2026-12-15 fixes the
  advisories on the versions up to 5.11.1, among them custom actions and nested forms that bypass
  `setEntityPermission()` or the `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and
  uploaded files saved under an executable or HTML extension.

### Added

- The admin screens in an EasyAdmin back office: with EasyAdminBundle 5.11 or later registered, `FlagAdminController`
  is grafted on every dashboard through `#[AdminRoute]` (`admin_flags_list`, `admin_flags_create`, `admin_flags_show`,
  `admin_flags_toggle` and `admin_flags_edit` under a dashboard whose route is `admin`), with the same operator, guard
  and forms, rendered in `@PhilFeatureFlags/easyadmin/layout.html.twig`; their links and redirections stay on the
  dashboard. The bundle's own routes work as before, without EasyAdmin.
- `FeatureFlagsAdmin::menuItem()`, the dashboard menu's link to the list (`MenuItem::linkTo()` on the `list` action).
- `FlagAdminController::NAME`, the flag-name alphabet as a route requirement.
- The admin templates receive `routes`, the route name of each screen for the request.

### Changed

- The admin templates link through `routes` instead of the bundle's route names; an application that overrides a
  screen should do the same, for its links to stay on an EasyAdmin dashboard.
- `FlagAdminController::list()` takes the request.
- The section on the layout in [the admin documentation](doc/admin.md) describes the EasyAdmin back office.

## 0.1.5-alpha - 2026-12-11

### Changed

- Accepts `phil/circuit-breaker` 0.2, the minor version its main branch opens, as well as 0.1.
- Accepts `phil/circuit-breaker-bundle` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.4-alpha - 2026-12-08

### Security

- Requires `phil/circuit-breaker-bundle` 0.2.1-alpha, whose `CircuitOpen` shows a URL by its origin alone; earlier
  versions are no longer accepted.

### Changed

- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.

## 0.1.3-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.1.2-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `twig/twig` 3.31,
  `phil/circuit-breaker-bundle` 0.2), and of each development requirement (`doctrine/doctrine-bundle` 3.4). The states
  of the flags are read through the type provider of the connection, as DBAL 4.6 asks, instead of the static
  `Type::getType()`.

### Fixed

- `phil/circuit-breaker-bundle` 0.2 is accepted beside 0.1: the package did not install beside the version published on
  2026-11-20.

## 0.1.0-alpha - 2026-11-11

### Added

- Flags, providers, state store, once-per-request evaluation, reasons and error codes named after the OpenFeature
  specification (`STATIC`, `TARGETING_MATCH`, `SPLIT`, `DEFAULT`, `DISABLED`, `ERROR`; `FLAG_NOT_FOUND`,
  `PARSE_ERROR`, `GENERAL`), without an OpenFeature dependency. An evaluation never throws: a provider or a state
  source that fails gives an `ERROR` evaluation, off, logged on the `feature_flags` channel and memoized for the
  request; `Evaluation::failed()`. `FlagEvaluator` resolves the context on every
  evaluation and memoizes per context, under a memo key built once per context instance and held in a `WeakMap`, so
  a flag read before the firewall loads the user never answers for that user. `FlagEvaluator::definition()`,
  `FlagDefinition::readsAnyOf()` and `Rule::reads()`, the attribute a rule reads. `FlagCatalog` tells an absent
  flag from an unreadable one: `unreadable()`, `lookup()` and `UnreadableEntry`.
- Targeting (membership, stable percentage rollouts).
- A/B experiments and exposure counting.
- Metadata and expiry.
- Audited toggle and editor, revisions, conflicts.
- A flag per circuit of `phil/circuit-breaker-bundle`, `circuit-open.<key>`, inactive and of kind `ops`, declared by
  `ForceOpenFlagsPass`; `FlagCircuitOverride`, tagged `phil_circuit_breaker.override`, forces the circuit open while
  its flag is on.
- Database store (Doctrine DBAL, schema listener), tested on SQLite, MySQL 8 and PostgreSQL. A stored row that no
  longer reads is unreadable, not absent: its flag evaluates as `PARSE_ERROR`, and `DiagnosableFlagProvider` lists it
  as an `UnreadableFlag` with its reason.
- Controller attribute, route condition, Twig functions, tested in a kernel. A route condition refuses, with
  `FlagNotRoutable`, a flag with a rule or an experiment on the subject or the tenant, which it would evaluate before
  authentication; such a flag guards its controller with `#[IsFeatureEnabled]`.
- Listing command with `--fail-on-expired`, tested in a kernel; it names each unreadable flag with its reason.
- Admin screens, same-origin guard, tested in a kernel. The list and a page of its own show an unreadable flag with
  its reason; it is neither toggled, edited, nor created again under its name. The flag page reports only the outcomes `toggled`, `created`
  and `edited` of `done`, never other text from the query string.
- `FeatureFlagsDataCollector`, which keeps what a request evaluated as a `FlagsReport`, and its profiler template.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
