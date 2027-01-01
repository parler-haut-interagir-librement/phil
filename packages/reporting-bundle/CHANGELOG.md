# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/reporting-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.6-alpha.

### Fixed

- The stylesheet read five sizes `phil/ux-css` does not declare, and so ignored the scale of the site. It reads the
  declared ones: `--phil-space-lg`, `--phil-space-md`, `--phil-space-xs`, `--phil-radius-md` and `--phil-text-sm`.

## 0.4.5-alpha - 2026-12-26

### Security

- A CSV or TSV cell that starts with a line feed, or with one of the signs `=`, `+`, `-` and `@` in full width, which
  some spreadsheets read as the ASCII ones, is written after an apostrophe too: it could run as a formula.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.4.4-alpha - 2026-12-22

### Fixed

- The last day of a period is right around a change of time, when the clock runs in a timezone that has one: it was an
  hour off.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.4.3-alpha - 2026-12-18

### Security

- Refuses `symfony/http-foundation`, `symfony/mailer`, `symfony/mime` and `symfony/security-core` before 8.2.2 when
  installed: the package runs them when the application has them, and the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/mailer` `CVE-2026-149610` and `CVE-2026-151733`;
  `symfony/mime` `CVE-2026-149604` (high), `CVE-2026-149605` (high), `CVE-2026-149606` (high), `CVE-2026-149607` and
  `CVE-2026-149608`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.4.2-alpha - 2026-12-16

### Security

- `DirectoryScheduledRunLog` no longer writes the run of a schedule through a link: `fopen()` followed a symbolic link,
  creating its target, and a hard link shares its target, so that a link planted in the directory while it was open to
  other users had the run written to a file out of the directory. A schedule's file that is a symbolic or hard link, or
  anything but a regular file, is now refused before it is opened, with a `RuntimeException`.
- Refuses `symfony/ux-live-component` before 3.9.1 when installed: the security releases of Symfony UX of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/ux-live-component` `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`,
  `CVE-2026-152733`, `CVE-2026-152734` and `CVE-2026-153407`.

## 0.4.1-alpha - 2026-12-15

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

## 0.4.0-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/stimulus-bundle`, `symfony/ux-live-component`, `symfony/ux-twig-component`), for its
  hardening of the requests the components answer; earlier versions are no longer accepted, even where they are
  optional: the conflict rises from 3.8.1 to 3.9.
- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

### Added

- A schedule queues the report of a run once, however many times the run is delivered — two workers without a shared
  lock, a message Messenger delivers again. `RunScheduledReport` carries the moment the run was due, which Symfony
  Scheduler gives. `RunScheduledReportHandler` claims the run — the schedule's period and that moment — in
  `ScheduledRunLog`, the new port, before it queues the job, does nothing for a run already claimed, and releases it
  when the job cannot be queued, so that the retry queues it. `DirectoryScheduledRunLog` keeps the last run of each
  schedule in a file of its own under `runs/` of the `directory` store, under an exclusive lock;
  `InMemoryScheduledRunLog` keeps it for the `memory` store. A schedule more frequent than its period, such as
  `every: 1 hour` over `period: today`, delivers one report per run. See [Reports](doc/reports.md#one-report-per-run).

## 0.3.1-alpha - 2026-12-02

### Changed

- The `json` format hands its rows to the stream in pieces of 8 KiB instead of one write per row: a report of 100 000
  rows is written to a file three times as fast, with the same bytes, and the memory stays bounded by one piece and
  one row. See [Reports](doc/reports.md#the-formats).
- `symfony/translation` is required, no longer suggested: its `LocaleSwitcher`, whose locale the `Metric` and `Chart`
  components follow when given none, is always there to give the page its locale back after a sub-request. PHP's default
  locale serves only an application that turns the translator off.

### Fixed

- The `PhilReporting:Metric` and `PhilReporting:Chart` components without a `locale` write their figures in the
  current locale of Symfony's `LocaleSwitcher`, and in PHP's default locale only without one: a sub-request in another
  language, which leaves PHP's default locale behind, no longer changes the language of the rest of the page.
  `symfony/translation-contracts` is required.

## 0.3.0-alpha - 2026-12-01

### Added

- `RunReportHandler` handles a Mailer transport past the limit of its own `rate_limiter`: it throws a
  `RecoverableMessageHandlingException` whose delay is the limiter's, for Messenger to run the job again once the
  limiter allows it, the job kept. See [Reports](doc/reports.md).

### Changed

- `mail.from` is optional: without it, a mailed report takes the Mailer's global `From` header,
  `framework.mailer.headers.From`, so that the site names its sender once. `GlobalSenderPass` fails the build when the
  `mail` delivery is enabled with neither; an empty `mail.from` is refused. `MailDelivery` takes a `?string` sender.
- The schedule `phil_reporting` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_reporting` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock
  `scheduler_phil_reporting` of `lock.factory` when that service exists. The application's own
  `scheduler.schedules.phil_reporting` passes over these options; the doc says how to share the pool and the lock
  between hosts.

## 0.2.1-alpha - 2026-11-25

### Added

- `LiveRequestsTest`: the component through the requests of LiveComponent 3.8.1, which serves it under its name only,
  renders nothing of it on a 422 raised before its action, and answers a redirection without `X-Live-Url`.

### Changed

- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.

### Security

- Conflicts with `symfony/ux-live-component` before 3.8.1, which fixes the advisories of 2026-11-24: a batched request
  without an action that rendered a component past its `#[IsGranted]`, and a component of its own route still reached
  through `/_components`. The development requirements take it at 3.8.1 and `symfony/ux-twig-component` at 3.8.
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.2.0-alpha - 2026-11-24

Two reports for a learning system, the training hours and costs by period and
organisational unit, and the template of Quebec's 1 % of payroll for workforce skills development. A minor version
and not a patch: three ports join those of 0.1, and an application that connects a `TrainingSource` sees two more
reports among its own. See [Training hours and costs](doc/training.md) and
[The 1 % of payroll template](doc/quebec-one-percent.md).

### Added

- `TrainingSource`, `UnitDirectory` and `PayrollSource`: the activities of a learning system in a currency, the path of
  an organisational unit from its root, the payroll of a period; `TrainingActivity` — its day, hours in hundredths,
  cost and eligible cost in minor units, unit — and `UnitNode`, each bounded.
- `TrainingLedger`, the activities totalled by period — the whole period, or its months, quarters or years — and by
  unit, with the units below it or alone, in the order of the tree, at most 50 000 totals; `TrainingTotals`,
  `TrainingStep`, `CurrencyAmounts`.
- The report `training_hours`: hours, costs and eligible costs by period and unit, with the parameters `step`,
  `include_below`, `unit` and `locale`.
- The report `training_quebec_1_percent`: hours, costs, eligible costs, payroll, the required investment of 1 %, the
  eligible costs as a share of the payroll, the shortfall and the threshold of two million dollars, by period, with
  the parameters `step`, `payroll` and `locale`.
- `TrainingHeadings`, the titles and headings in the `phil_reporting` domain, in English and French;
  `TrainingParameters`; `TrainingReportsPass`, which leaves the training reports out of an application without a
  `TrainingSource`.

### Changed

- `Period::split()` declares a list that is never empty.
- Requires the latest minor of each dependency (`symfony/service-contracts` 3.8), and of each development requirement
  (`symfony/ux-live-component` 3.8.1, `twig/twig` 3.31, `symfony/ux-twig-component` 3.8, `easycorp/easyadmin-bundle`
  5.10, …): `symfony/ux-live-component` 3.8.1 fixes CVE-2026-133774 and CVE-2026-133778.

## 0.1.3-alpha - 2026-11-18

The jobs and exports of the `directory` store are readable by their owner alone from
the moment they exist, and an open store directory is narrowed to its owner. See
[The directory of the claim check](doc/installation.md#the-directory-of-the-claim-check).

### Added

- `DirectoryJobStore`'s and `DirectoryExportStore`'s argument `tightenOpenDirectory`, and the option
  `tighten_open_directory`, true by default: false refuses a directory open to its group or to other users instead of
  narrowing it.

### Changed

- The `directory` store narrows an existing directory open to its group or to other users to `0700` before it keeps a
  file, and fails, naming the directory and its mode, when it cannot.
- A job and an export are written as temporary files of the directory created `0600`, then given their names in one
  step once they are whole; a failure leaves no file, nor a temporary one. A directory reached through a symbolic link
  is used where the link points.

### Security

- A job, which holds its recipients and parameters, was written with the default mode before it was narrowed to
  `0600`, and so was an export: in a directory open to them, other users of the machine could read them while they
  were written. Neither is readable by another user at any moment.

## 0.1.2-alpha - 2026-11-15

### Added

- PNG charts, where the `resvg` PHP extension is loaded and `phil_reporting.png.fonts` lists the fonts to draw them
  with: `ChartDrawing::png()` and `hasPng()`, through the `Rasterizer` of phil/svg-chart; `ChartResponses`, the chart
  of a series source as a PNG download; `ChartedReport` and `ReportChart`, the chart a report names, which the `mail`
  delivery shows as an image of its HTML part. The options `png.scale` and `png.max_pixels`. Without the extension or
  the fonts, `PngUnavailable` says the charts are SVG only, and an e-mail goes with its file alone.
- `ExportFailed`: a file of the directory store that cannot be created, or a stream that cannot be flushed and closed,
  fails the export — the file cut short removed, the job left for Messenger to retry.
- The documentation of the back office's assets in EasyAdmin, and of the minute after which Caddy cuts a streamed
  download that its client stops reading.

### Changed

- The stylesheet's path is written to the `asset_mapper` extension, and only when AssetMapperBundle is registered,
  instead of `framework.asset_mapper`.
- `ReportStream::close()` checks that the stream was flushed and closed.
- `phil/svg-chart` 0.1.1 is required, for its rasterizer.

## 0.1.1-alpha - 2026-11-14

### Changed

- The caption of the bars of `render="html"` is hidden for screen readers alone by the bundle's stylesheet, with the
  class `phil-reporting-bars__caption`, instead of a class of PHIL UX: the templates carry no class of a kit and draw
  the same beside Tailwind.

## 0.1.0-alpha - 2026-11-11

### Added

- `PhilReportingBundle`, configured under `phil_reporting`: the time zone, the size of the charts, the most rows of a
  report, the store and its directory, the deliveries, the dashboards and the schedules; the stylesheet mapped for
  AssetMapper as `phil-reporting`.
- `Period`, a span from its start included to its end excluded, cut in buckets by `split()`; `Metric`, with its
  `MetricFormat` — number, percent, currency —; `Series` and `SeriesSet`, bounded to 500 labels and 24 series;
  `InvalidFigures`.
- `PeriodPreset` — today, yesterday, the last 7 or 30 days, this or last month, the last 12 months, this or last year —
  with the period before it; `Periods`, counted in whole days of the configured time zone.
- `MetricSource` and `SeriesSource`, the data-source port: every service implementing one is found by its static
  `key()`, through `Sources`.
- `Dashboards`, `Dashboard` and `Widget` from the configuration, a period from the address accepted only among those a
  dashboard offers, and a dashboard restricted to a role refused without the role or without an authorization checker.
- The components `PhilReporting:Dashboard`, `PhilReporting:LiveDashboard`, `PhilReporting:Metric` and
  `PhilReporting:Chart`; `ChartDrawing`, the SVG image of `phil/svg-chart` and horizontal bars of HTML and CSS;
  `MetricReading`, a metric and its change written in a locale; the translations in English and French.
- `ReportDefinition` and `ReportFormat`, found by key through `Reports`, which writes a report row by row and stops it
  at the configured number of rows with `ReportTooLarge`; `CsvFormat`, `TsvFormat` and `JsonFormat`, the cells a
  spreadsheet would read as formulas neutralised; `ReportStream`, the stream a report is written to or read from,
  which accepts only an open stream.
- `ReportRequest` and `ReportJob`, written as JSON and read back without unserializing; `JobStore` and `ExportStore`,
  the claim check, kept in a private directory or in memory; `ReportRunner`, which exports, delivers and forgets, and
  dispatches `ReportExported`.
- `ReportQueue` and the messages `RunReport` and `RunScheduledReport`, carrying identifiers only, with their handlers;
  the failures of the bundle never retried.
- `ReportSchedule` and `Schedules`, and the `phil_reporting` schedule of Symfony Scheduler.
- `ReportDelivery`, with `MailDelivery`, the file attached to an e-mail sent by the mailer's transports, and
  `NotificationDelivery`, the report announced on the channels of Notifier.
- `ReportResponses`, a report streamed as a download; the command `phil:reporting:export`; `ReportingAdmin`, a
  dashboard as a page of EasyAdmin.
