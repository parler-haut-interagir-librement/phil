# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/monitoring-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.7.0-alpha.

### Added

- `HeartbeatStatus::$aheadOfClock` tells a last beat dated more than a minute ahead of the clock; the check
  `heartbeats` is then degraded, for a server whose clock is wrong hid a late task.

### Changed

- `Queues::failed()` answers `null` for a transport that could not be read, and `QueueSummary` says so with
  `countFailed` and `waitFailed`. A template of yours that replaces `queues.html.twig` is to test them.
- **Break.** `HeartbeatStore` keeps the alert of a beat: `isAlerted()` and `markAlerted()` take the beat, and
  `deliveries()` and `markDelivered()` are new. A store of your own is to be adapted: see [Extension
  points](doc/extension-points.md#the-heartbeat-store). A lateness already alerted when you upgrade is alerted once
  more.
- The summaries of the health checks, and `Failing` and `Recovering` before them, are written in the default language
  of the site, in English or French. A monitor that looks for one of these texts is to be adapted; the statuses do not
  change.

### Fixed

- The page of the queues declares the language of the request, `fr-CA` as well as `fr`, outside EasyAdmin: a French page
  said it was in English, and a screen reader read it with an English voice.
- The page of the queues shows how many times a failed message was retried: it showed 0 for every message that
  Messenger had moved to the failure transport.
- The page of the queues shows the seconds of a wait: 60 and 119 seconds both read `1 min`, on either side of a
  threshold.
- The documentation says what the number of messages leaves out with Doctrine, what the alerts by email need, and how
  to remove the failed messages from the console.
- A transport that cannot be read no longer takes down the page of the queues: it is shown as unavailable and logged,
  and the others are shown.
- A channel that fails no longer has the alert of a late task sent again to the others at every round, nor keeps it
  from them: each channel, and each recipient of an email or a text message, is sent to on its own, and only what
  failed is tried again.
- A task that ran while its alert was being sent is alerted at its next lateness: it stayed silent.
- An "email" or "sms" channel without an admin recipient is logged once per lateness, as documented: the notifier of
  Symfony refused it, and the alert failed at every round. A chat channel receives one message, whatever the number of
  admin recipients.
- A beat from a server whose clock is up to a minute behind no longer replaces a later one.

## 0.6.1-alpha - 2026-12-29

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/monitoring.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.
- A wide table scrolls in its own frame, which the keyboard reaches, instead of widening the page.
- The maintenance answer, in JSON, as a page or in plain text, carries `Vary: Accept`, so that a cache keeps the forms
  apart.

## 0.6.0-alpha - 2026-12-26

### Added

- `queue_wait.<transport>.max_age`: the check `messenger_wait.<transport>` is also degraded when its oldest due message
  was sent more than `max_age` seconds ago, beside `max_delay`; `QueueWaitCheck` takes it as its fourth argument. See
  [Messenger queues](doc/queues.md#the-wait).
- `queue_wait.<transport>.redeliver_timeout`, 3600 seconds by default as in Messenger: give it the value of the
  transport when that one is changed. `DoctrineQueueWaitReader` takes it as its fifth argument.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Fixed

- A message left by a worker that stopped is counted again in the wait of its transport once `redeliver_timeout` has
  passed, when Messenger delivers it anew: it was left out until its removal, and the page could show a message and `no
  message due` for the same transport. Its delay counts from the end of the timeout, its age from its sending.

## 0.5.1-alpha - 2026-12-22

### Fixed

- A scheduled task is due after the time set around a change of time, when the clock runs in a timezone that has one: it
  was an hour off.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.5.0-alpha - 2026-12-18

### Added

- `phil:monitoring:health --format=json` writes the report of the detailed view: the status, when it was checked
  and each check; the exit code is unchanged.
- A Symfony AI Mate extension, through `extra.ai-mate` of `composer.json`: the tool `phil-monitoring-health` gives a
  coding agent that report, run by the application's console. `symfony/ai-mate` is suggested, 1.0 beta or later. See
  `doc/health-checks.md`.

### Security

- Refuses `symfony/routing` and `symfony/security-core` before 8.2.2 when installed: the package runs them when the
  application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.4.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation` and `symfony/http-kernel` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`.

## 0.4.0-alpha - 2026-12-15

The page of the queues is grafted on the dashboards of EasyAdmin. See
[Messenger queues](doc/queues.md#in-an-easyadmin-back-office).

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

- The page of the queues in an EasyAdmin back office: with EasyAdminBundle 5.11 or later registered, `QueuesController`
  is grafted on every dashboard through `#[AdminRoute]` (`admin_queues_index`, `admin_queues_retry` and
  `admin_queues_remove` under a dashboard whose route is `admin`), with the same role, token and forms, rendered in
  `@PhilMonitoring/easyadmin/layout.html.twig`; its forms and the redirection after an action stay on the dashboard.
  The bundle's own routes work as before, without EasyAdmin.
- `MonitoringAdmin::menuItem()`, a `MenuItem::linkTo()` on the page for a dashboard's menu, and
  `MonitoringAdmin::routes()`, `MonitoringAdmin::dashboardRoute()` and `MonitoringAdmin::LAYOUT`.
- The page of the queues receives `routes`, the route name of each action for the request.
- The `phil_monitoring` translation domain, in English and French: the texts of the page of the queues and the label of
  `MonitoringAdmin::menuItem()`, which takes a translatable label as well as a string. See
  [Messenger queues](doc/queues.md#its-language).

### Changed

- `QueuesController::index()` takes the request.
- The page of the queues posts its forms through `routes` instead of the bundle's route names; an application that
  overrides the page should do the same, for its forms to stay on an EasyAdmin dashboard.
- The section on the layout in [Messenger queues](doc/queues.md#its-layout) describes the EasyAdmin back office.

## 0.3.0-alpha - 2026-12-11

A check is confirmed down only after consecutive failures, and up again only after consecutive successes. See
[Health checks](doc/health-checks.md#incident-thresholds).

### Added

- `health.consecutive_failures` and `health.consecutive_successes`, 1 by default: a check down before its threshold is
  reported degraded, `Failing, 1 of 3`, and a check back during its incident is reported down, `Recovering, 1 of 2`,
  until the threshold. A failure starts the successes over, and a success the failures; a degraded round counts as a
  success. The streaks are kept in `cache_pool`.
- `IncidentThresholds`, `CheckStreak`, `CheckStreakStore` and `CacheCheckStreakStore`; `HealthChecker` takes the
  thresholds, `CheckResult` carries `incidentSince`, and the detailed view gives `incident_since` for each check.

## 0.2.0-alpha - 2026-12-08

The wait of the messages due in a Doctrine transport is measured. See [Messenger queues](doc/queues.md#the-wait).

### Added

- `queue_wait` measures, for each transport of Doctrine it names, the age of its oldest due message and the delay of
  its most overdue since `available_at`: the page of the queues shows both, and the check `messenger_wait.<transport>`
  is degraded past `max_delay` seconds. A single message waiting is enough, which a count lets pass.
- `QueueWaitReader`, `QueueWait`, `QueueWaitCheck` and `DoctrineQueueWaitReader`; `Queues` takes the readers by
  transport, and `QueueSummary` carries `waitMeasured` and `wait`.

## 0.1.2-alpha - 2026-12-01

An alert without an admin recipient on the email or sms channel is logged. See
[Heartbeats](doc/heartbeats.md#the-alerts).

### Fixed

- `DeadManSwitch` takes the admin recipients from the `AdminRecipientsProviderInterface` alias, injected apart from
  the notifier, and logs a warning when an alert on the email or sms channel has no admin recipient: a notifier
  decorated by a class that does not implement the interface sent the alerts to no one on the email channel, without
  trace. The provider is dropped when the decorated service does not implement the interface.

### Changed

- The development requirements ask for the latest minor of each dependency (`doctrine/dbal` 4.6, `twig/twig` 3.31,
  `league/flysystem` 3.36, `league/flysystem-memory` 3.31).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.

## 0.1.1-alpha - 2026-11-18

The lock of an alert is renewed and checked before the notification and before the
mark. See [Heartbeats](doc/heartbeats.md#lock-lifetime).

### Fixed

- `DeadManSwitch` renews the lock of a task and checks it is still its own before notifying: a round whose lock expired
  while it read the alert mark could notify the lateness another round was alerting. A notification that outlasted the
  lock is logged as one that may have been sent twice, and the task is marked all the same.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilMonitoringBundle` and the `phil_monitoring` configuration: the clock, the cache pool, the checks and the token
  of `health`, the store and allow-lists of `maintenance`, the tasks, store and alerts of `heartbeats`, and the role,
  limit and layout of `queues`.
- `HealthStatus`, `CheckOutcome`, `CheckResult` and `HealthReport`: the status of a check — up, degraded or down —, its
  summary on one line of 200 characters, its duration, and a round of checks as healthy as its worst.
- `HealthCheck`, tagged `phil_monitoring.health_check` by autoconfiguration, and `HealthChecker`, which runs the checks
  in order, times them on the clock, and counts a check that throws as down, naming only the class of its exception.
- The checks of the configuration: `DatabaseCheck` for DBAL connections, `CachePoolCheck` for PSR-6 pools, Valkey or
  Redis among them, `MessengerTransportCheck` with a threshold of messages, `FilesystemCheck` with a threshold of free
  space, `FlysystemCheck` for storages, through a probe file of its own deleted whatever happens, and
  `HeartbeatsCheck`, degraded while a task is late.
- `HealthController` and the routes of `config/routes/health.php`: liveness without a check, readiness answering `503`
  when a check is down, and the detailed view for the bearer of the token, `404` without one; JSON, never cached.
- The maintenance mode: `MaintenanceState`, `MaintenanceStore`, `FileMaintenanceStore` for a flag file — an empty file
  counting —, `CacheMaintenanceStore` for a key of a pool, `Maintenance`, and `MaintenanceListener`, which answers
  `503` with `Retry-After` in JSON, from the template `@PhilMonitoring/maintenance.html.twig` or in plain text, but to
  the allowed routes, addresses, networks and roles; the health endpoints are always served.
- The heartbeats: `ExpectedTask`, `HeartbeatState`, `HeartbeatStatus`, `HeartbeatStore`, `CacheHeartbeatStore`, and
  `Heartbeats`, which records the beats of declared tasks only; `HeartbeatStatus::lateSince()`, the moment a late task
  was due.
- `HeartbeatTask` and `HeartbeatOnScheduledRun`: a message of Symfony Scheduler beats its task once its handler
  returned.
- `DeadManSwitch`, `WatchHeartbeats` and `WatchHeartbeatsHandler`: a task late is alerted once through Symfony
  Notifier, to the admin recipients when the notifier has them, until it beats again; an alert that cannot be sent is
  logged and tried again. Each task is alerted under a lock of Symfony Lock, from the `LockFactory` of
  `heartbeats.lock`, held a bounded time and released once the round is done: two workers or two servers never alert
  the same lateness twice.
- `Queues`, `QueueSummary`, `FailedMessage`, `QueuesController`, the routes of `config/routes/queues.php` and the
  template `@PhilMonitoring/queues.html.twig`: the messages of each transport, the failed messages of each failure
  transport without their content nor the text of their errors, and their retry or removal, posted with a CSRF token,
  for one role.
- `MonitoringPass`: the transports of the queues read from the receivers of Messenger, the queues removed without a
  bus, and their page without Twig, the router, the authorization checker or the CSRF token manager.
- The commands `phil:monitoring:health`, `phil:monitoring:heartbeat`, `phil:monitoring:watch` and
  `phil:monitoring:maintenance`.
- `MonitoringStatus` and `Monitoring`: the read model of the checks, the tasks and the maintenance, for another bundle
  to show.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
