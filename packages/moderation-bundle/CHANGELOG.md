# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/moderation-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.1-alpha.

### Changed

- The development requirements accept `phil/notifications-bundle` 0.10, the minor version its main branch opens, as well
  as 0.9.

### Fixed

- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.6.0-alpha - 2026-12-29

**When upgrading**: on MySQL and MariaDB, run the migration that the next `doctrine:migrations:diff` writes, which
brings the keys to `utf8mb4_bin` and keeps every row; a member who left the sandbox through another's approval is back
in it, and what they published in the meantime is to be reviewed. See [Upgrading from
0.5](doc/installation.md#upgrading-from-05). On PostgreSQL, there is nothing to run. If a migration that dropped the
unique indexes ran on MySQL, remove the duplicates written since, then the next diff adds them back. On SQLite, the next
diff writes one migration that rebuilds the tables with their rows; until it runs, the former constraints still refuse
the duplicates.

### Security

- On MySQL and MariaDB, `Ada` no longer leaves the sandbox when `ada` does: the schema listener did not give its
  platform to `ModerationTables::configure()`, so that the tables created by `doctrine:migrations:diff` folded case and
  accents, and a new member could publish without review. The notes, statements, appeals and reports of two such members
  were read together. The keys now take the `utf8mb4_bin` collation that the documentation promised.
- Refuses `phil/notifications-bundle` before 0.9.0-alpha, its latest security release, when installed; earlier
  versions are no longer accepted.

### Fixed

- `doctrine:migrations:diff` no longer writes a migration that drops the unique indexes that keep a decision to one
  statement of reasons and one appeal, `uniq_phil_moderation_statement_decision` and
  `uniq_phil_moderation_appeal_decision`: every diff after the first did, and that migration removed them on MySQL and
  failed on PostgreSQL. The tables now declare them as unique indexes, which is how Doctrine reads them back.

### Changed

- The development requirements take `phil/notifications-bundle` 0.9, the minor version released with it, and no
  earlier one.

## 0.5.1-alpha - 2026-12-26

### Changed

- The development requirements take `phil/notifications-bundle` 0.8, the minor version released with it, and no earlier
  one.
- The development requirements accept `phil/privacy-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `phil/notifications-bundle` before 0.8.0-alpha, its latest security release, when installed; earlier versions
  are no longer accepted.

## 0.5.0-alpha - 2026-12-22

### Changed

- **Break.** The pages draw the `Select` recipe of `phil/ux-kit-bundle` where they drew `NativeSelect`, which the kit
  merged into it: install `select` in place of `native-select`. The control is the same `select`, under the `data-slot`
  `select`, its options under `select-option`.
- The alerts take the new `Alert` of `phil/ux-kit-bundle`: the refusal of a form and the surge of reports in
  `danger` instead of `destructive`; rendered with the page, none takes a live role any longer (`alert` or `status`).
- The development requirements take `phil/incident-mode-bundle` 0.2, the minor version released with it, and no earlier
  one.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.4.0-alpha - 2026-12-18

To update: run the migration `doctrine:migrations:diff` writes, which creates the tables `phil_moderation_appeal` and
`phil_moderation_deferral`. An application with its own `ReportRepository` or `DecisionRepository` follows the changed
signatures below.

### Added

- The appeal of a decision, as article 20 of the European Digital Services Act asks: the member a decision restricted
  appeals it from the page of its statement of reasons, once, within `appeals.window` days (183 by default and at the
  least). Another role than the one that decided resolves it, never the moderator who decided: `Appeals::resolve()`
  refuses them. A reversed hiding or removal restores the content and is kept in the history under the reviewer's role;
  the member reads the outcome and the answer, never the reviewer's name. Pages `phil_moderation_appeals`,
  `phil_moderation_appeal` and `phil_moderation_statement_appeal`; events `AppealFiled` and `AppealResolved`;
  `appeals: false` turns them off.
- Hiding for review after reports: with `review_hold.reports` set (off by default), the report that brings the open
  reports from distinct members to that number hides the content until a moderator reviews it, with a report of source
  `review_threshold` and the reason most reports gave. Its author reads that reason through
  `phil_moderation_review_hold()` and `@PhilModeration/_review_hold.html.twig`; nobody else does. Event
  `ContentHeldForReview`.
- Deferred reports: a moderator sets the open reports of a target aside until a date within 90 days, with a motive;
  the target leaves the queue and comes back on its own, or on `Deferrals::resume()`, a decision or a hiding for
  review. Form on the page of a target; event `ReportsDeferred`.
- The export of a member holds their appeals and the reports they deferred; the erasure deletes their appeals and takes
  them out of the appeals they resolved and of the deferrals they made.

### Changed

- `ReportRepository::queue()` and `countOpenTargets()` take the moment past which a deferred target waits outside the
  queue, and `DecisionRepository` gains `find()`.

- The development requirements take `phil/notifications-bundle` 0.7, the minor version published on 2026-12-16, and no
  earlier one.
- The development requirements take `phil/ux-kit-bundle`, the new name of `phil/ux-kit`, which the suggestions name too.

### Security

- The erasure of a member takes the comment they wrote off the reports they made, with their name: the comment, theirs
  and given to them by the export, stayed in `phil_moderation_report`. A test reads the raw rows of every table after an
  erasure, with `AssertsRawErasure` of `phil/privacy-bundle`.
- Requires `symfony/ux-twig-component` 3.9.1: the security release of Symfony UX of 2026-12-16 pairs it with the patched
  `symfony/ux-live-component`, which requires it, and earlier versions are no longer accepted.
  `symfony/ux-twig-component` has no advisory of its own; the advisories of `symfony/ux-live-component` it goes with:
  `CVE-2026-152708`, `CVE-2026-152709`, `CVE-2026-152722`, `CVE-2026-152727`, `CVE-2026-152733`, `CVE-2026-152734` and
  `CVE-2026-153407`.

## 0.3.6-alpha - 2026-12-16

### Security

- A temporary hide can no longer leave a content hidden outside the moderation queue. `TemporaryHides::hide()` hid the
  content before filing its report, so a comment the report refused, or a report that could not be saved, left the
  content hidden with no report for a moderator to review. The report is now built and queued first, then the content
  hidden: a refused comment changes nothing, and a hide that fails leaves an open report on a content still shown.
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

## 0.3.5-alpha - 2026-12-15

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

## 0.3.4-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.
- Refuses `easycorp/easyadmin-bundle` before 5.11 when it is installed, 5.11 escaping the formatted value of
  `ColorField` in its `title` attribute and bounding the page number of an index; the advisories fixed in 5.10.1 and
  5.10.2 (GHSA-c5xv-2j99-45jj, GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay
  excluded.

## 0.3.3-alpha - 2026-12-08

To update: run the migration `doctrine:migrations:diff` writes, which widens the identifier columns of the moderation
tables to 36 characters; the rows already there keep their 32.

### Changed

- Reports, decisions, statements of reasons and member notes are identified by a UUID v7 from `symfony/uid`, now
  required, in lowercase RFC 9562 form (36 characters, ordered by creation time) instead of 32 random hexadecimal
  characters. `Identifiers::LENGTH` becomes 36 and the identifier columns of the moderation tables `VARCHAR(36)`; the
  32 characters of a row written before are still read, `Identifiers::PATTERN` accepting both.
- The pages of a statement of reasons and of a note to remove take `AdminController::ID`: `Requirement::UUID` of the
  Routing component, or 32 hexadecimal characters.
- `ext-sodium` is no longer required.

### Deprecated

- `AdminController::HEX`, which matches only the 32 hexadecimal characters of an identifier made before this version:
  use `AdminController::ID`.

### Fixed

- The documentation names `phil/trust-levels-bundle`, not `phil/trust-levels`, as the package that brings the adapter
  of `TrustedHiders`: the README, [Hooks](doc/hooks.md) and [Extension points](doc/extension-points.md).

## 0.3.2-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/notifications-bundle` 0.5, the minor version of its main branch and no
  earlier one, so that the package installs on its own beside that bundle.
- The development requirements accept `phil/privacy-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.

### Fixed

- The queue of the moderators, the public journal and the list of a member's statements of reasons read `?page=` into
  `PageQuery` with `#[MapQueryString]` and `skip_invalid_attributes`: a value that is not a whole number (`?page=abc`,
  `?page[]=2`) shows the first page instead of answering 400, a page below 1 the first, and a page above 100 000 the 100
  000th, so that the offset of the query stays bounded.

## 0.3.1-alpha - 2026-11-25

### Changed

- The development requirements accept `phil/notifications-bundle` 0.4 and `phil/privacy-bundle` 0.3, the minor versions
  of their main branches and no earlier one, so that the package installs on its own beside those bundles.
- Requires the latest minor of each dependency (`doctrine/dbal` 4.6, `twig/twig` 3.31, `symfony/ux-twig-component`
  3.8, `symfony/translation-contracts` 3.8), and of each development requirement (`doctrine/orm` 3.8,
  `doctrine/doctrine-bundle` 3.4, `easycorp/easyadmin-bundle` 5.10, `symfony/dom-crawler` 8.2, …).
- The development requirements take `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes
  GHSA-f7rw-7wx5-3c54: a link to a route, like the menu links of this bundle, passed its `routeParams` to the controller
  of that route as arguments.

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- Conflicts with `easycorp/easyadmin-bundle` below 5.10.4, the release that fixes GHSA-f7rw-7wx5-3c54: an application
  cannot install this bundle next to a vulnerable EasyAdmin, which stays optional.

## 0.3.0-alpha - 2026-11-20

The incident mode is that of `phil/incident-mode-bundle`, which the queue offers when
it is registered. See [Upgrading from 0.2](doc/incident-mode.md#upgrading-from-02).

### Added

- The Flex recipe in `recipe/0.3`, without the `incident` key, which this version refuses; `recipe/0.1` keeps serving
  the versions 0.1 and 0.2.
- `Infrastructure\IncidentMode\IncidentProposal`: the link to the page of the incidents of `phil/incident-mode-bundle`
  for the role of its administration, and the proposal of an incident when reports surge and none is in force.
- `ModerationServices::INCIDENT_ROLE_PARAMETER`.
- Functional tests of a sign-up, an invitation and a form refused through the checkpoints of
  `phil/incident-mode-bundle` while an incident suspends them.

### Changed

- The incident mode is offered when `phil/incident-mode-bundle` is registered with its administration on, and its
  role, `phil_incident_mode.admin.role`, decides who sees it; `phil/incident-mode` installed alone no longer is.
- `AdminController` takes an `IncidentProposal` in place of the role and the panel of the incidents.
- `ModerationPrivacy` no longer takes the store of the incidents: the incidents a member started or lifted are
  answered by `phil/incident-mode-bundle`.

### Removed

- The `incident` key of the configuration — `role`, `presets`, `without`, `spare_established` —, now refused.
- The services of `phil/incident-mode` the bundle registered: the store and its schema listener, the presets,
  `IncidentMode`, the lifting by Messenger and its handlers, `IncidentRestrictions` and the alias of
  `EstablishedMembers`.
- `IncidentPanel`, `CurrentMemberRestrictions`, the pages `phil_moderation_incidents`, `phil_moderation_incident_start`
  and `phil_moderation_incident_lift`, their template and their EasyAdmin routes, and
  `ModerationAdmin::incidentsMenuItem()`.
- The Twig function `phil_moderation_suspended()`: `phil_incident_suspended()` of `phil/incident-mode-bundle` answers.
- The `incidents` of a member's export, and `phil_incident_activation` in the effects of the erasure.

## 0.2.0-alpha - 2026-11-18

Members, targets and the identifiers of the five tables compare byte by byte on MySQL
and MariaDB. See [Upgrading from 0.1](doc/installation.md#upgrading-from-01).

### Changed

- `ModerationTables::configure()` and `ModerationTables::tables()` take the platform of the connection, and the schema
  listener gives it: on MySQL and MariaDB, the identifiers of the rows and decisions, `target_type` and `target_id`,
  and the members — `reporter`, `moderator`, `author`, `member`, `recipient` — take the `utf8mb4` character set and
  the `utf8mb4_bin` collation. PostgreSQL and SQLite keep their default, which compares bytes already.

### Security

- Under the default case-insensitive collation of MySQL and MariaDB, a member whose identifier differed from another's
  only by case read the statements of reasons addressed to the other, the moderation read their notes together, a
  member left the sandbox for both, and deciding on a target closed the open reports of a target that differed from it
  only by case: the stores select by member and target in SQL.

## 0.1.0-alpha - 2026-11-15

### Added

- `MemberId`, a stable identifier that refuses an e-mail address, and `TargetReference`, a type and an identifier.
- `ModerationTarget`, the contract each package implements for its content, registered by autoconfiguration;
  `ProfileTarget` over the application's `MemberProfiles`.
- `Reports`: one report per member and target while it is open, reasons from the configuration, reports of the bundle
  for held, flagged and hidden content.
- Roles of the moderation in the configuration: the first held, the target types each covers.
- `Decisions`: dismiss, approve, hide, restore, remove, warn; applied by the target's package, closing the open
  reports; the history per target and per author.
- `StatementsOfReasons`: a decision that hides, removes or warns comes with a statement of reasons to the author — the
  reason, the terms or the law it rests on (`ReasonGrounds`), the facts, whether a report or automated detection
  prompted it, the ways to contest it (`Redress`) —, its `Grounds` checked before the action is applied; the member's
  pages of their statements; the notification through `phil/notifications-bundle` when the configuration names its
  type.
- `ModerationQueue`: one queue for every registered type, by the role of the moderator.
- `Submissions`: the hook of the watched words (port `WordScreen`) and of the first-post sandbox (port
  `SandboxPolicy`, `FirstPostSandbox` by default), left on the first approval.
- `TemporaryHides`: hiding by trusted members (port `TrustedHiders`), reviewed by the moderation.
- `MemberNotes`, the notes of the moderation on a member.
- `PublicJournal`: the public decisions with their role, never the moderator.
- `ReportSurge`, and the incident mode wired and proposed when `phil/incident-mode` 0.2 is installed, with its
  `IncidentRestrictions`, which spares the established members of its port `EstablishedMembers` from the restrictions
  configured; `CurrentMemberRestrictions` asks it for the member of the current request.
- The events `ReportFiled`, `DecisionTaken`, `ContentHeld`, `ContentHiddenByMember` and `StatementIssued`.
- Five DBAL tables, their moments in UTC, added to the schema the ORM generates.
- The pages of the moderation, the report form, the public journal and the statements of reasons of a member, drawn
  with recipes of the PHIL UX kit, in English and French; the same pages grafted on every EasyAdmin dashboard.
- `TokenCurrentMember` and `TokenCurrentModerator`, which read `ModerationMember`, never the user identifier.
- `ModerationPrivacy`, the export and the erasure through `phil/privacy-bundle`.
- A Flex recipe, a benchmark, and the documentation in `doc/`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
