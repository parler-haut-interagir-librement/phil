# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/terms-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.7.1-alpha.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.
- The development requirements accept `phil/legal-notices` and `phil/legal-notices-bundle` 0.3, the minor version their
  main branches open, as well as the earlier ones.
- The development requirements take `phil/identity-provider-bundle` 0.10, and no earlier one.

### Security

- An administrator who acts as a member, with the `switch_user` of the firewall, no longer accepts the terms in their
  place: the gate lets them through, and the acceptance page answers `403`.
- The proof of an acceptance names the text that was read: when the language of the site changes between the page and
  its form, the texts are shown again in the new one. A copy of `accept.html.twig` takes the hidden field `locale` and
  the message `accept.language_changed`.

### Fixed

- A member who refuses a new version can export their data and ask for their erasure: the gate lets the pages of
  `phil/privacy-bundle` through, those of cookies and consents included. See [the gate](doc/acceptance.md#the-gate).

## 0.7.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; a member let through by another's acceptance is asked for their
own. See [Upgrading from 0.6](doc/installation.md#upgrading-from-06). On PostgreSQL, there is nothing to run.

### Security

- On MySQL and MariaDB, the acceptance of `Ann` no longer lets `ann` or `ánn` through: the schema listener did not give
  its platform to `TermsTables::configure()`, so that the tables created by `doctrine:migrations:diff` folded case and
  accents. The export and the erasure of a member's data reached the other's too, and only one of the two got the
  reminder of the day. The keys now take the `utf8mb4_bin` collation that the documentation promised.
- On MySQL and MariaDB, the acceptance of a member no longer counts for one whose identifier differs by final spaces
  only, which `utf8mb4_bin` ignores, and the export or the erasure of the second no longer reaches the acceptances and
  reminders of the first.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Fixed

- A member who owes the terms and a second factor of `phil/identity-provider-bundle` signs in again: the gate and the
  second factor sent them to each other for ever. The gate now runs after the second factor, at the priority 5 in place
  of 7, and lets through the challenge, its code and the sign-in with a passkey: the second factor first, the terms
  next, then the page asked for. See [upgrading](doc/installation.md#upgrading-from-06).
- A member who refuses the terms signs out by the logout a client of OpenID Connect asks for, too.
- A form sent while a version is to accept no longer gives its address as the page to come back to, which answered `405`
  after the acceptance: the member goes back to `/`.
- The answer of the gate, a problem in JSON or a redirect to the acceptance page, carries `Vary: Accept`, so that a
  cache keeps the two forms apart.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.
- The development requirements name `phil/webauthn-fixtures`, which the tests use.

## 0.6.1-alpha - 2026-12-26

### Changed

- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements accept `phil/ujo` 0.4, the minor version its main branch opens, as well as 0.3.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.6.0-alpha - 2026-12-22

### Changed

- **Break.** The pages draw the `Select` recipe of `phil/ux-kit-bundle` where they drew `NativeSelect`, which the kit
  merged into it: install `select` in place of `native-select`. The control is the same `select`, under the `data-slot`
  `select`, its options under `select-option`.
- The development requirements take `phil/ujo` 0.3, the minor version published on 2026-12-18, and no earlier one.
- The acceptance page and the publication form follow the new `Alert` of `phil/ux-kit-bundle`: a refusal is in
  `danger`, and no notice rendered with the page takes a live role.

### Removed

- The Shadcn kit of the Symfony UX Toolkit is no longer supported: the pages are drawn by `phil/ux-kit-bundle` alone,
  and the development requirements drop `symfony/ux-toolkit` and `twig/html-extra`.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.5.2-alpha - 2026-12-18

### Changed

- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.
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

## 0.5.1-alpha - 2026-12-16

### Changed

- The development requirements take `phil/text-diff` 0.3 and `phil/ujo` 0.2, the minor versions published on 2026-12-15,
  and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/security-core` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.
- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.5.0-alpha - 2026-12-15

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

- The administration in an EasyAdmin back office: with EasyAdminBundle 5.11 or later registered, `TermsAdminController`
  is grafted on every dashboard through `#[AdminRoute]` (`admin_terms_list` and `admin_terms_publish` under a
  dashboard whose route is `admin`), with the same role, token and form, rendered in
  `@PhilTerms/easyadmin/layout.html.twig`; their links and the redirection after a publication stay on the dashboard.
  The bundle's own routes work as before, without EasyAdmin.
- `TermsAdmin::menuItem()`, the dashboard menu's link to the list (`MenuItem::linkTo()` on the `list` action),
  `TermsAdmin::routes()` and `TermsAdmin::dashboardRoute()`, the routes of a request.
- `TermsAdminController::POLICY_KEY`, the policy-key alphabet as a route requirement.
- The administration templates receive `routes`, the route name of each page for the request.

### Changed

- `TermsAdmin::menuItems()` is removed: `TermsAdmin::menuItem()` gives the link alone, to the controller
  (`MenuItem::linkTo()`) instead of the route `phil_terms_admin_list` (`MenuItem::linkToRoute()`), and opens the list
  inside the dashboard. A dashboard that yielded from `menuItems()` yields `menuItem()` instead.
- The administration templates link through `routes` instead of the bundle's route names; an application that
  overrides a page should do the same, for its links to stay on an EasyAdmin dashboard.
- The section on the layout in [the administration documentation](doc/administration.md) describes the EasyAdmin back
  office.

## 0.4.0-alpha - 2026-12-11

A third table, `phil_terms_reminder`, notes the reminders of the day. See [Upgrading
from 0.3](doc/installation.md#upgrading-from-03).

### Security

- Requires Symfony UX 3.9 (`symfony/ux-toolkit`, `symfony/ux-twig-component`), for its hardening of the requests the
  components answer; earlier versions are no longer accepted.
- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

### Added

- A member is reminded of a version once a day of the site's time zone, `timezone` of the configuration (UTC by
  default), however many times the scheduled run is delivered — two workers without a shared lock, a message Messenger
  delivers again, a schedule more frequent than a day.
  `SendTermsRemindersHandler` claims each batch in `ReminderLog`, the new port, before it sends it, sends only the
  members not claimed yet that day, releases the batch when the notifier fails so that the retry sends it, and forgets
  the days before at the end of the run. `DbalReminderLog` keeps the claims in `phil_terms_reminder`, whose primary key
  on policy, version, member and day refuses a second claim. The erasure of `AcceptancesPrivacy` deletes the member's
  claims and reports `phil_terms_reminder` as deleted.

## 0.3.3-alpha - 2026-12-08

### Security

- `TokenMemberResolver` recognizes an email address by `phil/email-address` instead of PHP's `FILTER_VALIDATE_EMAIL`, in
  every form an address can take: a domain or letters of another script, a quoted part before the @, an IP address for a
  domain. A user identifier in one of these forms no longer passes for a stable identifier under
  `phil_terms.stable_identifiers`. Requires `phil/email-address` 0.1.

## 0.3.2-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/notifications-bundle` 0.5, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- The schedule `phil_terms` is stateful by default: the bundle prepends `stateful: true` and
  `process_only_last_missed_run: true` to `scheduler.schedules.phil_terms` of Symfony 8.2, so that a worker that
  restarts resumes where the last one stopped, sends a missed run once, and runs under the lock `scheduler_phil_terms`
  of `lock.factory` when that service exists. The application's own `scheduler.schedules.phil_terms` passes over these
  options; the doc says how to share the pool and the lock between hosts.

## 0.3.1-alpha - 2026-11-25

### Changed

- The development requirements take `twig/html-extra` 3.31.1 or later, which fixes the advisories of its sandbox
  published on 2026-11-24.
- The development requirements accept `phil/notifications-bundle` 0.4, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.3.0-alpha - 2026-11-24

Each acceptance proves the text accepted, with two nullable columns of `phil_terms_acceptance`. See [Upgrading from
0.2](doc/installation.md#upgrading-from-02).

### Added

- `Acceptance` keeps `locale`, the locale whose text the member was shown, and `textSha256`, the SHA-256 of the HTML
  `PolicyTexts::toHtml()` renders from that text; `phil_terms_acceptance` keeps them in `locale` and `text_sha256`,
  both nullable for the acceptances recorded before them. `Terms::accept()` takes the locale shown as a last argument
  — the acceptance page and `SignupAcceptances::record()` give the request's —, falls back to `default_locale`, then
  to the first locale of the version, and `Terms::textMatches()` checks the proof against the version kept.
  `PolicyVersion::textLocale()` names the locale whose text `text()` gives. The export of `phil/privacy-bundle` lists
  both. The [acceptance guide](doc/acceptance.md#proving-the-text-accepted) says how to prove the text accepted.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.3 and `phil/privacy-bundle` 0.3, the minor versions
  of their main branches and no earlier one, so that the package installs on its own beside those bundles.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `twig/twig` 3.31, `symfony/ux-twig-component`
  3.8, `symfony/service-contracts` 3.8, …), and of each development requirement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4, `easycorp/easyadmin-bundle` 5.10, `symfony/ux-toolkit` 3.8, …). The dates and
  booleans of a row are read by the DBAL types themselves instead of the static `Type::getType()`, which DBAL 4.6
  deprecates.

## 0.2.0-alpha - 2026-11-18

Members and policies compare byte by byte on MySQL and MariaDB. See [Upgrading from
0.1](doc/installation.md#upgrading-from-01).

### Changed

- `TermsTables::configure()` takes the platform of the connection as its second argument, and the schema listener
  gives it: on MySQL and MariaDB, `policy` of `phil_terms_version` and `member` and `policy` of
  `phil_terms_acceptance` take the `utf8mb4` character set and the `utf8mb4_bin` collation. PostgreSQL and SQLite keep
  their default, which compares bytes already.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, an acceptance by the member `Ann` let `ann`
  through the acceptance gate without accepting the policy, and the export of a member's data held the acceptances of
  a member whose identifier differed only by case.

## 0.1.0-alpha - 2026-11-15

### Added

- `Policy`: a key, whether its version in force must be accepted to go on, the days after which an acceptance is
  asked again, and whether its versions name the licence of the contributions; `Policies`, in the order of the
  configuration.
- `PolicyVersion`: a number, the text of up to 32 locales of 256 KiB each, a `TextFormat` (plain text or UJO
  (Universal JSON Output)), the moments of publication and of effect, and the material flag, the first version always
  material, and the SPDX identifier of the contribution licence when its policy names one; never changed once built.
- `Acceptance`: a member, a version, a moment, an `AcceptanceChannel` (signup, form, API, import) and, optionally, a
  network; `Identifiers`, the shapes of the policy keys, member identifiers, locales and licences; `InvalidTerms`,
  whose reason is a translation key.
- The `PolicyVersionRepository` and `AcceptanceRepository` ports and their DBAL adapters on `phil_terms_version` and
  `phil_terms_acceptance`, added to the schema the ORM generates by `TermsSchemaListener` when the ORM is installed;
  `TermsTables` and `RowReader`. Every read and write goes through DBAL; the moments are written and read back in UTC
  (`datetime_utc_immutable`), whatever the time zone of the server.
- `VersionCatalog`: the versions of each policy read once per request and dropped on `kernel.reset`, with the version
  in force, the version required and the latest material version at a moment.
- `Terms`: `publish()`, numbered after the latest version and checked in its format, and `accept()`, of the version in
  force or a later one; the `VersionPublished` and `TermsAccepted` events.
- `ContributionLicences`, the licence a member's contribution was published under at a moment: the highest version
  of the licensing policy the member had accepted and that was in force, as a `ContributionLicence`; the licence field
  of the administration and the licence shown on the public and acceptance pages.
- `AcceptanceChecker`, what a member has to accept at a moment, renewal included; `Outstanding`, the members not in
  order with a policy, read 500 at a time from the `MemberSource` port the application names.
- The `MemberResolver` port and `TokenMemberResolver`, the user identifier of the security token, built only when
  `stable_identifiers` declares that it is never an email address, and refused when it is shaped like one.
- `AcceptanceGate` on `kernel.request`: a page sent to the acceptance page, an API answered `403` with a problem as
  `application/problem+json`, the bundle's routes and the exempt routes and paths let through.
- `AcceptanceController`, the acceptance page with one checkbox per version, never ticked in advance; `Pages`, the
  templates, the CSRF token and the local address to come back to.
- `PolicyController`: the version in force, each version at its own address, and the changes from one version to
  another; the `PolicyTexts` port and `PolicyTextRenderer`, plain text escaped in paragraphs, UJO through `phil/ujo`,
  changes through `phil/text-diff`.
- `TermsAdminController`, the policies with their versions, their moments shown in the time zone of the
  administration, and the form that publishes one; `TermsAdmin`, the link of an EasyAdmin menu.
- `TermsAcceptanceTypeExtension`, the `terms_acceptance` option of a form, and `SignupAcceptances`, which keeps the
  acceptances of a valid signup form.
- The `TermsNotifier` port, `NotificationsNotifier` and `OutstandingAudience` over `phil/notifications-bundle`; the
  `SendTermsReminders` message, its handler and `TermsSchedule`.
- The types `phil_terms.published` and `phil_terms.reminder` declared to `phil/notifications-bundle` by the bundle, with
  their title and body in English and French.
- The `AddressMasker` port and `NetworkMasker` over `phil/ip-anonymizer`; `AcceptancesPrivacy`, the export and the
  erasure of `phil/privacy-bundle`.
- `phil:terms:outstanding`; `phil:terms:check-legal-links`, the check that the footer links of
  `phil/legal-notices-bundle` exist and that the layout of the terms pages shows them.
- The routes of the pages and of the administration, their Twig templates, and the messages of the `phil_terms`
  domain in English and French. The templates draw their parts with the recipes of the PHIL UX kit or the Shadcn kit
  of the Symfony UX Toolkit (`PhilTermsBundle::RECIPES`), called by the names of `phil_terms_kit()`: `TermsTwig`,
  `KitComponents` and `KitSubdirectoryPass`, which reads the components subdirectory of the Toolkit. They pass only the
  props both kits share and write no word of their own.
- The configuration `phil_terms`: `connection`, `clock`, `default_locale`, `locales`, `timezone`, `kit_subdirectory`, `policies`,
  `member_resolver`, `stable_identifiers`, `member_source` (required), `notifier`, `gate`, `network`, `pages`,
  `admin`, `notifications` and `reminders`; `policies.<key>.contribution_licence`.
- The benchmark of the gate.
- The Flex recipe in `recipe/0.1`: the bundle registered, `config/packages/phil_terms.yaml` with two policies and
  `config/routes/phil_terms.yaml` with the public pages, and `App\Terms\Members` and `App\Terms\CurrentMember`, which
  name nobody until the application completes them.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
