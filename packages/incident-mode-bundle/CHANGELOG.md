# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/incident-mode-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Fixed

- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

### Changed

- The development requirements accept `phil/audit-bundle` 0.5, the minor version its main branch opens, as well as
  0.4.

## 0.2.1-alpha - 2026-12-26

### Changed

- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `phil/audit-bundle` before 0.4.2-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.

## 0.2.0-alpha - 2026-12-22

### Changed

- **Break.** The pages draw the `Select` recipe of `phil/ux-kit-bundle` where they drew `NativeSelect`, which the kit
  merged into it: install `select` in place of `native-select`. The control is the same `select`, under the `data-slot`
  `select`, its options under `select-option`.
- The development requirements take `phil/audit-bundle` 0.4, the minor version published on 2026-12-18, and no earlier
  one.
- The pages follow the new `Button` and `Alert` of `phil/ux-kit-bundle`: the buttons that start or lift an incident
  and the alerts are in `danger`; the refusal and the administration alerts, rendered with the page, take no live role,
  and the notice keeps `role="status"`, as a page may load it later.

### Removed

- The Shadcn kit is no longer supported: `phil/ux-kit-shadcn` leaves the suggestions, and the pages are drawn and
  tested with `phil/ux-kit-bundle` only.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.7-alpha - 2026-12-18

### Changed

- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.
- Refuses `symfony/form` before 8.2.2 when installed: the package runs it when the application has it, and the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/form` `CVE-2026-151734` and `CVE-2026-149616`.

## 0.1.6-alpha - 2026-12-16

### Changed

- The development requirements take `phil/audit-bundle` 0.3, the minor version published on 2026-12-15, and no earlier
  one.
- The development requirements take `phil/privacy-bundle` 0.6, the minor version published on 2026-12-11, and no earlier
  one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core` and
  `symfony/serializer` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high),
  `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/serializer` `CVE-2026-149609` (high),
  `CVE-2026-149611` (high), `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high),
  `CVE-2026-149615` and `CVE-2026-149636`.

## 0.1.5-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), for its hardening of the requests the
  components answer; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-08

### Changed

- The pages that extend and lift an incident take its identifier as `phil/incident-mode` 0.2.1 gives it, a UUID
  (`Requirement::UUID` of the Routing component), as well as the 32 hexadecimal characters of an incident started
  before; `phil:incident:extend` and `phil:incident:lift` describe their argument as a UUID.

## 0.1.3-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.
- The schedule `incident_mode` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.incident_mode` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock
  `scheduler_incident_mode` of `lock.factory` when that service exists. The application's own
  `scheduler.schedules.incident_mode` passes over these options; the doc says how to share the pool and the lock between
  hosts. The options follow `lifting.schedule.name` when the application renames the schedule.

### Fixed

- The journal of the incidents read `?page=` into `PageQuery` with `#[MapQueryString]` and `skip_invalid_attributes`: a
  value that is not a whole number (`?page=abc`, `?page[]=2`) shows the first page instead of answering 400, a page
  below 1 the first, and a page above 100 000 the 100 000th, so that the offset of the query stays bounded.

## 0.1.2-alpha - 2026-11-25

### Changed

- The development requirements accept `phil/privacy-bundle` 0.3, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `twig/twig` 3.31, `symfony/ux-twig-component`
  3.8, `symfony/translation-contracts` 3.8, …), and of each development requirement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4, `symfony/ux-toolkit` 3.8, `twig/html-extra` 3.31).
- The development requirements take `twig/html-extra` 3.31.1 or later, which fixes the advisories of its sandbox
  published on 2026-11-24.

### Fixed

- The compiler pass that removes Messenger handlers runs before the one of
  `symfony/messenger`, which Symfony 8.2 registers in its own bundle at the default priority: the container no
  longer fails to build with a handler locator that names a removed service.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.

## 0.1.1-alpha - 2026-11-20

### Added

- `IncidentModeServices::ADMIN_ROLE_PARAMETER`, the container parameter `phil_incident_mode.admin.role`, set to the
  role of the administration while it is on: another bundle offers the page of the incidents to that role alone.
- `IncidentModeServices::DEFAULT_SCHEDULE_NAME` and `DEFAULT_SCHEDULE_FREQUENCY`, which `IncidentSchedule::DEFAULT_NAME`
  and `DEFAULT_FREQUENCY` now repeat.

### Fixed

- Without `symfony/scheduler`, building the container failed on the interface of `IncidentSchedule`, whose constants
  the configuration read for its defaults, even with `lifting.schedule` turned off: the defaults live on
  `IncidentModeServices`.

## 0.1.0-alpha - 2026-11-18

### Added

- `PhilIncidentModeBundle` and its configuration `phil_incident_mode`: the connection, the presets — the built-in ones,
  the application's own, some replaced or left out, their durations written `90m`, `2h` or `1d` and checked when the
  container is built —, the restrictions established members are spared from, the services of the members, the
  layout, the kit, the time zone, the status of a refusal, the administration, the lifting, the audit and the privacy.
- The services of `phil/incident-mode`: `DbalActivationStore` on the configured connection, `IncidentSchemaListener`
  on the ORM's schema of that connection, `Presets`, `IncidentMode` with the application's clock and event
  dispatcher, `IncidentRestrictions` with the port `EstablishedMembers` aliased to `NoEstablishedMembers` until the
  application points it at its own service.
- `DurationInput`: a duration as a person writes it, `90`, `45m`, `2h`, `3 days`, `1d 12h`, bounded, with a fuzz
  target; an amount of minutes, hours or days; a duration in its largest whole unit.
- `Checkpoint` and the port `CurrentMember`, with `SecurityCurrentMember`: whether a restriction applies to the member
  of the request, the suspensions with their end, and `guard()`, which throws `SuspendedByIncident` — an HTTP error,
  503 or the configured status, with `Retry-After`; a visitor answered from one read of the incidents in force, with a
  benchmark.
- `#[SuspendedDuring]` on a controller or its class, for every method or those named, and the route default
  `_suspended_during`, checked by `CheckpointListener`, which renders a refusal as the page of the suspension.
- `SuspendedDuringTypeExtension`: the option `suspended_during` of every form, which makes a submission invalid while
  a restriction it names applies, with the error that says until when.
- `SuspensionPage`: the refusal page, the public status page and its notice fragment, never kept by a shared cache;
  the banner `@PhilIncidentMode/_banner.html.twig`; `IncidentModeExtension`, the Twig functions
  `phil_incident_suspended`, `phil_incident_suspensions`, `phil_incident_sentence`, `phil_incident_moment`,
  `phil_incident_preset`, `phil_incident_restriction`, `phil_incident_duration` and `phil_incident_kit`;
  `IncidentWording`, what is suspended and until when in the visitor's language and the configured time zone, which
  it names.
- `IncidentAdminController` and `AdminRequest`: the administration page, for the configured role — the incidents in
  force, extended within their preset or lifted, the presets with their proposed and longest durations, the journal a
  page at a time —, every form posted with a stateless CSRF token, a refused form shown again with what went wrong;
  built from the recipes of the PHIL UX kit or of the Shadcn kit, named after the Toolkit's subdirectory.
- The commands `phil:incident:start`, `phil:incident:extend`, `phil:incident:lift` — with `--expired`, the sweep of a
  cron job — and `phil:incident:list`, with the journal and the presets, the moments in UTC.
- The automatic lifting: `MessengerLiftScheduler` on the configured bus and the handlers of the library, and
  `IncidentSchedule`, the recurring sweep of Symfony Scheduler; `IncidentModePass` falls back on the sweep of the
  command when the bus is not there.
- `AuditIncidents`, the incidents written to the trail of phil/audit-bundle when it is registered, without their
  reason; `IncidentPrivacy`, the incidents a member started or lifted exported and erased through phil/privacy-bundle
  when it is registered.
- Translations in English and French, the domain `phil_incident_mode`.
- The Flex recipe in `recipe/0.1`: the bundle, its configuration and the routes of the administration and of the status
  page.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
