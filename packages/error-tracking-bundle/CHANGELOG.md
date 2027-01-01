# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/error-tracking-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.
- The development requirements accept `phil/monitoring-bundle` 0.7, the minor version its main branch opens, as well
  as 0.6.

### Fixed

- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.3.1-alpha - 2026-12-29

### Fixed

- The pages have no inline style any more, which a strict content security policy refused: their look comes from
  `public/error-tracking.css`, which `assets:install` publishes.
- The pages follow the dark theme of the reader, and a long address breaks instead of widening a page of 320 pixels.
- A wide table scrolls in its own frame, which the keyboard reaches, instead of widening the page.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

### Security

- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.
- Requires `phil/error-tracking` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-26

See [Upgrade](UPGRADE.md).

### Added

- `request_headers` names the headers of the request to keep beside the default ones.
- `browser.rate_limit.alerts` bounds the new groups the browsers' reports announce, 10 per minute by default, all clients
  together.

### Changed

- **Break**: requires `phil/error-tracking` 0.2, whose `ErrorStore` has two more methods, and whose events keep a few
  headers only. An application with a store of its own implements them.
- An exception whose class carries `#[WithHttpStatus]` below 500, a refused access or a missing login among them, is no
  longer captured unless `capture.http.client_errors` is true. The Monolog handler leaves out the exceptions of client
  errors by the same rule: the kernel logs a 404 at the level `error`, and it came in that way.
- The development requirements accept `phil/rate-limit-bundle` 0.4, the minor version its main branch opens, as well as
  0.3.3.
- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- Accepts `phil/rate-limit` 0.2, the minor version its main branch opens, as well as 0.1.3.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements accept `phil/monitoring-bundle` 0.6, the minor version its main branch opens, as well as
  0.5.

### Fixed

- An error logged in a transaction that is then rolled back is no longer lost: the listener that receives the same
  exception afterwards captures it again.
- A capture that fails inside a transaction of the application no longer spoils it: on PostgreSQL, the race of two first
  events or a missing table made every later write of the application fail.
- An event and its group are written together or not at all: a group written without its event never alerted.
- A group resolved or ignored while an event of it was being captured went back to its former status.

### Security

- The token of a path declared in `token_path_prefixes` no longer stays in the frames, the culprit and the alert of an
  error raised by a script written in the page, nor in the headers `HX-Current-URL` and `X-Original-URL`. The raw address
  of the client and the tokens other headers carried are no longer kept. What is already in the store stays there until
  the purge: see [Upgrade](UPGRADE.md).
- An alert sent to a chat no longer calls its members nor hides an address behind another label: anyone could write such
  a text in a browser's report.
- The limit of the browsers' reports counts an IPv6 client by its network of 64 bits: one machine went past it by
  changing address. The counts start again once.
- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.2.3-alpha - 2026-12-22

### Changed

- The development requirements take `phil/monitoring-bundle` 0.5, the minor version published on 2026-12-18, and no
  earlier one.
- A test holds the list of the errors to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Fixed

- The window of the monitoring check lasts the time set around a change of time, when the clock runs in a timezone that
  has one: it was an hour off.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.

## 0.2.2-alpha - 2026-12-18

### Changed

- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

### Security

- Refuses `symfony/routing` and `symfony/security-core` before 8.2.2 when installed: the package runs them when the
  application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and
  `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `phil/rate-limit` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/serializer` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/serializer` `CVE-2026-149609`
  (high), `CVE-2026-149611` (high), `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high),
  `CVE-2026-149615` and `CVE-2026-149636`.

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
- Requires `phil/error-tracking` 0.1.3-alpha, released beside this version with its security fix (audit P-52); earlier
  versions are no longer accepted.

### Changed

- `ErrorTrackingAdmin::menuItem()` links to the controller (`MenuItem::linkTo()` on the `index` action) instead of the
  route of a dashboard (`MenuItem::linkToRoute()`), as the other bundles' links do: the link opens the list on the
  dashboard that renders the menu, and the method no longer takes the dashboard's route name. It returns a
  `ControllerMenuItem` instead of a `RouteMenuItem`.
- Accepts `phil/monitoring-bundle` 0.4, the minor version its main branch opens, as well as 0.3.
- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.1.5-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.
- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

## 0.1.4-alpha - 2026-12-08

### Security

- Requires `phil/ip-anonymizer` 0.1.1-alpha, which no longer lets the IPv4 address of a client through a 6to4, Teredo or
  NAT64 address; earlier versions are no longer accepted.
- Requires `phil/error-tracking` 0.1.2-alpha, which no longer accepts the versions of `phil/ip-anonymizer` before its
  security fix; earlier versions are no longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/notifications-bundle` 0.5, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- The development requirements take `phil/rate-limit-bundle` 0.2.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.

### Fixed

- The list of the error groups read `?page=` into `PageQuery` with `#[MapQueryString]` and `skip_invalid_attributes`: a
  value that is not a whole number (`?page=abc`, `?page[]=2`) shows the first page instead of answering 400, a page
  below 1 the first, and a page above 100 000 the 100 000th, so that the offset of the query stays bounded.

## 0.1.2-alpha - 2026-11-27

### Changed

- `WorkerFailureListener` listens to Messenger's `HandlerFailureEvent` as well: the event of a failed message carries
  the handler that failed under `handler`, and each handler that failed is captured as its own event. The names are
  kept weakly, for the message being handled, and forgotten at `kernel.reset`.

## 0.1.1-alpha - 2026-11-25

### Changed

- The page of a group reads each chain from the top down, the exception thrown first, each previous one marked
  "Caused by" and the root cause last marked "Root cause"; each run of frames under `vendor/` is folded into a
  `<details>` element that tells how many it holds and opens without script.
- The development requirements accept `phil/notifications-bundle` 0.4 and `phil/privacy-bundle` 0.3, the minor versions
  of their main branches and no earlier one, so that the package installs on its own beside those bundles.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `symfony/service-contracts` 3.8), and of each
  development requirement (`doctrine/orm` 3.8, `doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/ux-twig-component` 3.8, …).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.

### Fixed

- The bundle installs and compiles without `phil/monitoring-bundle`: the configuration no longer reads the highest
  threshold of new groups from `ErrorStoreCheck`, whose interface comes from that bundle, but from
  `NewGroupsThreshold::MAX`; the health check is registered only when that bundle is installed and enabled.
- The handler of the queued alerts is tied to the default bus, the one they are dispatched on: an application with a
  query bus beside it no longer finds the handler there, and its container compiles.
- The compiler pass that removes Messenger handlers runs before the one of
  `symfony/messenger`, which Symfony 8.2 registers in its own bundle at the default priority: the container no
  longer fails to build with a handler locator that names a removed service.

### Security

- The throttle of the browser errors counted each client by the HMAC of its address under the secret itself,
  `%kernel.secret%` by default, the same hash other bundles kept for the same address. `BrowserErrorReceiver` derives
  its key by HKDF-SHA256 under `phil_error_tracking.browser_throttle` (`BrowserErrorReceiver::USAGE`).
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.1.0-alpha - 2026-11-20

### Added

- `PhilErrorTrackingBundle` and the `phil_error_tracking` configuration: release, environment, project directory,
  sample rate, bounds, scrubbed fields, token path prefixes filtered in the address, the `Referer` and the `Origin`,
  ignored exceptions, truncated client address, throttle per group, capture
  points, storage, alerts, health check, administration pages off unless enabled, browser endpoint and clock.
- `SafeCapture`: the guard every capture point goes through, which never throws, refuses a capture while another
  runs, logs a failed capture once by its class, and takes a throwable once until the services are reset, the log
  record of its class, file and line included.
- `ExceptionListener` and `RequestSummaries`: the exception of a request captured with its reduced request, before the
  kernel logs it, client errors left out unless asked; the headers that carry the client's raw address through proxies
  never kept.
- `WorkerFailureListener`: a failed message captured once it will not be retried, unwrapped from Messenger's
  wrapper, tagged with its class and transport; the bundle's own alerts never captured.
- `ConsoleErrorListener`: the error of a command, tagged with its name and exit code.
- `ErrorTrackingHandler`: a Monolog handler for the records of a level and above, by their exception or their message;
  an exception a redacting processor such as phil/privacy-bundle's turned into an array keeps its class, its file and
  line, and its group.
- `DbalErrorStore`, `ErrorTables` and `SchemaListener`: the groups and the capped events in `phil_error_group` and
  `phil_error_event`, their instants in `datetime_utc_immutable`; `ErrorGroupReader`, the reads of the pages and the
  purge.
- `PurgeCommand`, `phil:error-tracking:purge`, by retention.
- `StatusCommand`, `phil:error-tracking:status`: the capture points on, whether the store answers and how many groups
  it keeps, and where the alerts go; a store that does not answer fails it, alerts without a destination warn.
- `AdminController` and its templates: the groups by status and page, a group with its latest events and traces, and
  the forms that resolve, ignore or reopen it, for one role, with a CSRF token, and the notice of alerts without a
  destination on both pages; the layout defines the `title` and `main` blocks.
- `ErrorTrackingAdmin` and `@PhilErrorTracking/easyadmin/layout.html.twig`: with EasyAdminBundle registered, the same
  pages grafted on every dashboard through `#[AdminRoute]`, rendered in EasyAdmin's content page, their links and
  redirections on the dashboard's routes, and the link of the dashboard's menu.
- `ChatterAlerter`, `MessengerAlerter`, `AlertErrorGroup` and `AlertErrorGroupHandler`: a chat message for a first
  event or a regression, queued with identifiers only or sent at once; on by default.
- `AlertDestination`, `UndeliveredAlerter` and `AlertsPass`: the degraded state of alerts that are on without a
  destination — no recipient, no audience, no chatter —, which fails nothing and is told by a warning per alert naming
  the group's fingerprint, the administration pages and the status command.
- `NotificationAlerter` and `ErrorGroupSubjects`: the alert as the notification type `phil_error_tracking.group_alert`
  of phil/notifications-bundle, to recipients or an audience, with its translations.
- `ErrorStoreCheck`: the health check of phil/monitoring-bundle, on the store and on a burst of new groups.
- `RateLimiterThrottle`: the throttles of the groups and of the browsers over `symfony/rate-limiter`;
  `LimiterCaptureThrottle`, the browsers counted by the limiter `phil_error_tracking.browser` of phil/rate-limit-bundle;
  the `RateLimitGuard` of phil/rate-limit, required, which refuses a rate limit without its component or, unless
  `single_server` is set, on a pool local to each server in `prod`, each configuration path reported.
- `BrowserErrorParser`, `BrowserError`, `BrowserErrorReceiver`, `Receipt` and `BrowserErrorController`: the endpoint
  of the browsers' errors, checked by media type, size, origin, token and throttle, its parser fuzzed; the page and the
  configured origins read by `phil/url`, the page kept normalised and without its query nor its fragment.
- The Stimulus controller `capture`, which reports the window's uncaught errors and rejections, bounded per page,
  fetched eagerly and mapped for AssetMapper under `@phil/error-tracking-bundle`; its tests under Node's test runner, run
  with the package's suites.
- The documentation in `doc/`, one file per topic, indexed by the README, with a guide from sentry-symfony to the
  capture points.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
- The Flex recipe in `recipe/0.1`: the bundle, `config/packages/phil_error_tracking.yaml`, with the release read from
  `APP_RELEASE` and the administration pages on, and their routes under `/admin/errors`.
