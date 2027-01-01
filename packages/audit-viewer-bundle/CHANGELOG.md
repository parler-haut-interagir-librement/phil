# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/audit-viewer-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.5-alpha.

### Changed

- Requires `phil/ddd` only, no longer `phil/ddd-bundle`, which it did not use. An application that uses
  `phil/ddd-bundle` itself requires it in its own `composer.json`.
- Accepts `phil/audit-bundle` 0.5, the minor version its main branch opens, as well as 0.4.

## 0.2.4-alpha - 2026-12-29

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

## 0.2.3-alpha - 2026-12-26

### Security

- The page of a segment says when the anchors cannot be read, and shows the segment as not verified:
  `phil/audit-bundle` 0.4.2 refuses anchors it cannot read whole instead of leaving them out. `segment.html.twig`
  receives a `status` whose state is `unverified` in that case only. The reason, which names a file of the server, is
  left to `phil:audit:verify`.
- Requires `phil/audit-bundle` 0.4.2-alpha, its latest security release; earlier versions are no longer accepted.
- A CSV cell that starts with one of the signs `=`, `+`, `-` and `@` in full width, which some spreadsheets read as
  the ASCII ones, is written after an apostrophe too: it could run as a formula.

## 0.2.2-alpha - 2026-12-22

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/audit-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-18

### Changed

- The package is now called `phil/audit-viewer-bundle`, as its class `PhilAuditViewerBundle` and its type
  `symfony-bundle` say: its namespace is `Phil\AuditViewerBundle\`. The `phil_audit_viewer` configuration and
  translation domain and the `@PhilAuditViewer` templates keep their names. `phil/audit-viewer` is no longer released;
  there is no alias.
- Requires `phil/ddd` 0.1 and `phil/ddd-bundle` 0.5: the domain errors, identifiers and events of the bundle come
  from `Phil\Ddd\…` (`DomainError`, `InvalidValue`…) instead of `Phil\DddBundle\Domain\…`, with no alias. An
  application that catches them by their former names changes its `use`.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/security-core` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and
  `CVE-2026-149627`.
- Requires `phil/ddd-bundle` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/audit-bundle` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-15

### Security

- Each row of the history of a record is asked for `PHIL_AUDIT_HISTORY` with its `AuditRow`, and a row refused is left
  out, as on the log page: an `AuditAccessPolicy` that narrows by site now holds on the history too. The record's
  `Subject` names a type and an id, not a site, so in a log shared between sites, without a current tenant, the history
  of `order 42` showed the actions, actors and fields of every site's order 42 (audit P-6). A page of a history may hold
  fewer rows than `page_size`; its link to the next page stays.
- Requires `easycorp/easyadmin-bundle` 5.11.2 or later: the security release of 2026-12-15 fixes the advisories on the
  versions up to 5.11.1, among them custom actions and nested forms that bypass `setEntityPermission()` or the
  `EA_ACCESS_ENTITY` voters, search, filters and sorting that read restricted fields, and uploaded files saved under an
  executable or HTML extension. The 22 advisories of 2026-12-15, all fixed in 5.11.2: `GHSA-6f79-wg5c-74vr` and
  `GHSA-cvr9-v475-4f6g` (high); `GHSA-3cr4-466w-9j8g`, `GHSA-3mpj-pg6f-9x92`, `GHSA-56hr-3hgv-4vhj`,
  `GHSA-5gf3-4xf8-c4gv`, `GHSA-7cqh-6xmc-mc82`, `GHSA-7jxc-c45j-363w`, `GHSA-8g6j-953x-4wh6`, `GHSA-8p36-cxcp-xg24`,
  `GHSA-f535-mffv-3hgr`, `GHSA-gv25-jrv5-cqj3`, `GHSA-hrrm-67rx-mcwv`, `GHSA-hv2m-4qpv-pj6g`, `GHSA-qgg8-6wx2-m7vw`,
  `GHSA-rh3m-7xvp-gfxc`, `GHSA-w7f5-c3qg-37r8`, `GHSA-wp2c-2c4w-fhmv` and `GHSA-xhhj-2rrf-xx5c` (moderate);
  `GHSA-2jh6-r7qp-8fg4`, `GHSA-3rf5-v82h-xgqv` and `GHSA-84qg-g3px-fp77` (low).
- Requires `phil/audit-bundle` 0.3.0-alpha, its latest security release; earlier versions are no longer accepted.

### Added

- `record_reads: true` records each page that shows rows of the log as a read in the trail, in the export's segment:
  the log with its filters (`read.audit.log`), one row (`read.audit.row`) and the history of a record
  (`read.audit.history`), with the actor; without an `AuditTrail`, such a page is refused rather than shown unrecorded.

### Changed

- Accepts `phil/ddd-bundle` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.4-alpha - 2026-12-11

### Security

- Requires Symfony UX 3.9 (`symfony/ux-twig-component`), for its hardening of the requests the components answer;
  earlier versions are no longer accepted.
- Requires `easycorp/easyadmin-bundle` 5.11 or later, which escapes the formatted value of `ColorField` in its `title`
  attribute and bounds the page number of an index; the advisories fixed in 5.10.1 and 5.10.2 (GHSA-c5xv-2j99-45jj,
  GHSA-79rr-99xc-qph7, GHSA-h56q-w6ch-5948, GHSA-mfxg-4563-r7p4, GHSA-h72x-jh3r-wmqj) stay excluded.

### Changed

- Accepts `phil/audit-bundle` 0.2, released beside this version, as well as 0.1.
- Requires `phil/ddd-bundle` 0.3, the minor version published on 2026-12-01, and no earlier one.

## 0.1.3-alpha - 2026-11-26

### Changed

- Accepts `phil/ddd-bundle` 0.2 as well as 0.1 (`^0.1@dev || ^0.2@dev`), so that it installs beside the typed identifiers in
  controllers and the Serializer.

## 0.1.2-alpha - 2026-11-25

### Security

- Requires `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on 2026-11-24.
- Requires `easycorp/easyadmin-bundle` 5.10.4 or later, the release that fixes GHSA-f7rw-7wx5-3c54: a link to a route,
  like the menu links of the log and the chain, passed its `routeParams` to the controller of that route as arguments.

## 0.1.1-alpha - 2026-11-24

### Changed

- A test proves that an anonymous token is refused `PHIL_AUDIT_VIEW` and `PHIL_AUDIT_HISTORY`, with or without a role of
  the history, with roles any signed-in user holds, under a policy that allows everything and is then never asked, and
  under each strategy of the access decision manager.
- Requires the latest minor of each dependency (`twig/twig` 3.31, `easycorp/easyadmin-bundle` 5.10), and of each
  development requirement (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `doctrine/doctrine-bundle` 3.4,
  `symfony/ux-twig-component` 3.8, …).

## 0.1.0-alpha - 2026-11-14

### Added

- `AuditViewerController`, the pages of the audit log under every EasyAdmin dashboard: the log with its filters and
  its cursor pages, one row with its payload — its fields when a `PayloadReader` reads its version — and whether it
  matches its hash, the history of one record, the state of the hash chain grouped by site and the verification of a
  segment; every response private and not stored. Each row a page of the log lists is asked for `PHIL_AUDIT_VIEW`
  with its `AuditRow`, and each segment of the chain page with its name, so that an `AuditAccessPolicy` that narrows by
  record or by site holds on the lists too; a row refused is left out.
- The CSV export of the log's filters, at most `export_limit` rows read, each asked for `PHIL_AUDIT_EXPORT` with its
  `AuditRow` and left out when refused, behind a CSRF token, recorded in the trail —
  `audit.export`, the actor, the filters and the limit — before its first line; a cell a spreadsheet would read as a
  formula — it starts with `=`, `+`, `-`, `@`, a tab, a carriage return or a line feed — is written after a `'`.
- `AuditFilters`, the filters of the page read from a query string or a form — the tenant among them —, the period in
  the viewer's time zone, a date-time of the wrong shape refused before it is parsed.
- `AuditHistoryActions`, an EasyAdmin actions extension: a "History" action on the detail page and the index of every
  CRUD controller whose entity implements `Auditable`, shown to whoever is granted `PHIL_AUDIT_HISTORY` on the record.
- `AuditViewerVoter`, which grants `PHIL_AUDIT_VIEW`, `PHIL_AUDIT_HISTORY` and `PHIL_AUDIT_EXPORT` to their roles,
  asked with the row, the record or the segment, and says why; it grants only once the application's
  `AuditAccessPolicy`, when there is one, allows the attribute on its subject, so that it never widens access under
  the `affirmative` strategy; `AuditViewerAdmin::menuItems()`, the links of a dashboard's menu.
- The keys `role`, `export_role`, `history_role`, `access_policy`, `history_action`, `export_segment`,
  `export_limit`, `page_size` and `timezone`; the port `AuditAccessPolicy`.
- The fuzz target `log-filters`.
- The templates, extending EasyAdmin's content page, and the translations of the `phil_audit_viewer` domain in English
  and French.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
