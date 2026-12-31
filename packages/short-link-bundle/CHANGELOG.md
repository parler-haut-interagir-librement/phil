# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/short-link-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.1-alpha.

### Fixed

- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.3.0-alpha - 2026-12-29

### Added

- `ShortLink::revision()` and `ShortLinkDraft::$revision`, which tell a draft older than the link.

### Fixed

- The form of a short link opened before someone else changed the link no longer undoes that change, such as turning a
  disabled link back on: it is refused, with a message. A template of yours that replaces `admin/form.html.twig` skips
  the hidden fields and keeps `form_end()`.

## 0.2.0-alpha - 2026-12-26

### Changed

- **Break.** The list of the links writes a plain table, marked `data-slot="table"`, without the classes `isTable…` that
  `phil/ux-css` 0.9 no longer has.
- **Break.** The fields, the notice and the pagination of the administration are marked by the `data-slot` of the kit,
  `field`, `alert`, `pagination` and their parts, without the classes `isField…`, `isAlert…` and `isPagination…`, which
  `phil/ux-css` 0.9 no longer has. The styles of a site that read any of these classes read the `data-slot` instead.
- Suggests `phil/ux-css`, and refuses it before 0.9 when installed.
- Accepts `phil/rate-limit` 0.2, the minor version its main branch opens, as well as 0.1.3.
- The development requirements accept `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Refuses `phil/analytics-bundle` before 0.4.1-alpha when installed, its latest security release; earlier versions are no
  longer accepted.
- Requires `phil/redirects-bundle` 0.2.4-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-22

### Changed

- The development requirements take `phil/analytics-bundle` 0.4, the minor version published on 2026-12-18, and no
  earlier one.
- The list of the links is read for display only: a change made to a link of `ShortLinkRepository::page()` is not
  stored.
- A test holds the list of the links to its number of queries, so that no query is added for each row. The development
  requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Refuses `twig/twig` before 3.32.1 when installed: the security release of Twig of 2026-12-21 fixes the advisories on
  the earlier versions, which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`,
  `CVE-2026-156285` and `CVE-2026-156286`.
- Requires `phil/redirects-bundle` 0.2.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-18

### Changed

- The development requirements take `phil/analytics-bundle` 0.3, the minor version published on 2026-12-16, and no
  earlier one.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/form`, `symfony/routing` and `symfony/security-core` before 8.2.2 when installed: the package runs
  them when the application has them, and the security releases of Symfony of 2026-12-16 fix the advisories on the
  earlier versions, which are no longer accepted. The advisories fixed: `symfony/form` `CVE-2026-151734` and
  `CVE-2026-149616`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.
- Requires `phil/rate-limit` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/redirects-bundle` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-16

### Changed

- Accepts `phil/redirects-bundle` 0.2, the minor version its main branch opens, as well as 0.1.
- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.
- The development requirements take `phil/safe-http` 0.5, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel` and `symfony/serializer` 8.2.2: the security releases of
  Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/serializer` `CVE-2026-149609`
  (high), `CVE-2026-149611` (high), `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high),
  `CVE-2026-149615` and `CVE-2026-149636`.
- Requires `phil/redirects-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/qr-code` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/qr-code` 0.1.2-alpha, which checks the addresses of an email content with `phil/email-address`; earlier
  versions are no longer accepted.

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.
- The development requirements take `phil/safe-http` 0.3.0-alpha, released beside this version; earlier versions are no
  longer accepted.

## 0.1.1-alpha - 2026-12-01

### Changed

- Requires the latest minor of each dependency (`doctrine/orm` 3.8, `doctrine/dbal` 4.6, `symfony/polyfill-php86`
  1.43), and of each development requirement (`doctrine/doctrine-bundle` 3.4, `twig/twig` 3.31,
  `symfony/translation-contracts` 3.8).
- The development requirements take `twig/twig` 3.31.1 or later, which fixes the advisories of its sandbox published on
  2026-11-24.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.

### Fixed

- The list of the short links reads `?page=` into `PageQuery` with `#[MapQueryString]` and `skip_invalid_attributes`: a
  value that is not a whole number (`?page=abc`, `?page[]=2`) shows the first page instead of answering 400.

### Security

- Requires `phil/redirects-bundle` 0.1.2-alpha, which conflicts with an EasyAdmin open to GHSA-f7rw-7wx5-3c54; earlier
  versions are no longer accepted.

## 0.1.0-alpha - 2026-11-20

### Added

- `PhilShortLinkBundle` and its configuration `phil_short_link`: the short link domains, one per locale if needed, the
  home of their root, the codes, the targets, the rate limit, the QR codes, the administration, the patterns of
  visitors and the analytics.
- `SqidCodec`, identifiers in the Sqids format with a configurable alphabet, minimum length and blocklist, bounded
  decoding and a canonical check, with a fuzz target; `CodeGenerator`, codes of random numbers; `DefaultBlocklist`.
- `ShortLink`, its `LinkTerms` and `LinkState`: a code, a target, a redirect status, a query policy, a label, a locale,
  a start, an end, a maximum number of visits, a count of visits of people and a count of visits of machines
  (`robotVisits()`, the column `robot_visits`), without any visitor data.
- `VisitorClass` and the port `VisitorClassifier`, with `KnownVisitorClassifier`: each visit told a person, a robot, a
  prefetch (`Sec-Purpose`, `Purpose`, `X-Purpose`, `X-Moz`) or a link preview of a messaging service, from known
  patterns of the `User-Agent` that the configuration `visitors` extends, bounded, with a fuzz target and a benchmark;
  only the class is kept, on `ShortLinkVisit`, and only people count towards a link's visits and its maximum.
- `ShortLinks` and `ShortLinkDraft`: creation, change, enabling and removal through the same checks — absolute targets
  read by phil/url, allowed hosts, no link to a short domain, an optional check through phil/safe-http, drawn or chosen
  codes, locales with a domain, and a rate limit per author.
- `ShortLinkResolver` on the resolver of phil/redirects-bundle, and `ShortLinkListener`, which answers the short link
  domains before the routing with a redirect, a `404` or a `410`, counts each visit atomically, and tells the
  `VisitRecorder`s after the response.
- `DoctrineShortLinkRepository`, its atomic count of a visit, and its tests on SQLite, MySQL and PostgreSQL.
- The administration — list, search, form, enabling, removal, QR codes in SVG and PNG — in English and French, with the
  class names of the PHIL UX kit, and `ShortLinkType`.
- `RateLimiterCreationThrottle`, `SafeHttpTargetCheck` and `AnalyticsVisitRecorder`, which counts the visits of people.
- The Flex recipe in `recipe/0.1`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
