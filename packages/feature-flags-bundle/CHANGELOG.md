# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/feature-flags-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.3-alpha.

### Changed

- Requires `phil/ddd` only, no longer `phil/ddd-bundle`, which it did not use. An application that uses
  `phil/ddd-bundle` itself requires it in its own `composer.json`.

## 0.3.2-alpha - 2026-12-29

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.3.1-alpha - 2026-12-22

### Changed

- `updated_at` of `phil_feature_flags_definition` and `phil_feature_flags_state` is written and read as
  `datetime_utc_immutable` instead of `datetime_immutable`: the moment of a change no longer depends on the timezone of
  PHP or of the clock (CT-05). The SQL type of the columns does not change, so no migration follows. The rows written
  while PHP ran in another timezone than UTC keep their wall time: convert them once with
  `phil-dev utc:convert phil_feature_flags_definition.updated_at phil_feature_flags_state.updated_at --from=<timezone>`
  of `phil/dev-tools` 0.9, `--force` to write. See `doc/database-store.md`.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/circuit-breaker-bundle` 0.3.3-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.3.0-alpha - 2026-12-18

### Changed

- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.
- Accepts `phil/enums` 0.4, the minor version its main branch opens, as well as 0.3.

### Security

- Requires `phil/circuit-breaker-bundle` 0.3.2-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/routing` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`.
- Requires `phil/circuit-breaker-bundle` 0.3.1-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-15

### Security

- Refuses `easycorp/easyadmin-bundle` before 5.11.2 when it is installed: the security release of 2026-12-15 fixes the
  advisories on the versions up to 5.11.1, among them custom actions and nested forms that bypass
  `setEntityPermission()` or the `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and
  uploaded files saved under an executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2:
  `GHSA-6f79-wg5c-74vr` and `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`,
  `GHSA-56hr-3hgv-4vhj`, `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`,
  `GHSA-8p36-cxcp-xg24`, `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`,
  `GHSA-qgg8-6wx2-m7vw`, `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c`
  (moderate); `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).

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
- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.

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
