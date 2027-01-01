# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/accessibility-statement` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.6-alpha.

### Changed

- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Requires `phil/accessibility-check` 0.1.4-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Requires `phil/accessibility-check` 0.1.3-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-16

### Changed

- Requires `phil/url` 0.2, the minor version published on 2026-12-15, and no earlier one.

### Security

- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-11

### Added

- `Framework`: the standard a law or a policy imposes on web content, by its edition — EN 301 549 V3.2.1, the edition
  cited in the Official Journal of the EU, and V4.1.1, published by ETSI on 2 September 2026 and not cited yet;
  CAN/ASC-EN 301 549:2024; SGQRI 008 3.0 —, with its title, its page, the language of that page and the target it
  requires (`requiredTarget()`): WCAG 2.2 AA for V4.1.1, WCAG 2.1 AA for the others.
- `ConformanceTarget` takes the `Framework` it is made under, the key `framework` of the plain data; a target weaker
  than the one its framework requires, by its version of WCAG or its level, is refused with the reason
  `framework_target`. `ConformanceTarget::meets()` and `Standard::isAtLeast()` compare targets and versions.
- `Statement::$reviewedAt`, the key `reviewed_at`: when the version was last checked to be still accurate, shown apart
  from its publication; a review earlier than the publication is refused with the reason `review_date`. A version
  `StatementGenerator` writes is not reviewed yet.
- `Statement::reviewedOn()`: the same version reviewed at a later moment, for a review recorded after the publication;
  a moment before the review already recorded is refused with the reason `review_order`.
- `StatementReader::moment()`: one moment read as a statement writes it, a date at midnight UTC or a moment with its
  offset, refused with the reason `invalid_value` otherwise.
- `Framework::url()` and `language()` take a locale: CAN/ASC-EN 301 549 is linked to its French page at Accessibility
  Standards Canada (accessibilite.canada.ca) for a French locale, and to its current English address otherwise, the
  former one being a redirect.

## 0.1.2-alpha - 2026-12-08

### Changed

- Requires `phil/url` 0.1.6-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- The email of a `FeedbackContact` is checked by `phil/email-address` instead of PHP's `FILTER_VALIDATE_EMAIL`, as in
  the other PHIL packages: an address whose domain is in another script, `andre@exemple.québec`, is accepted; a quoted
  part before the @, an IP address for a domain and a space around the address are refused. Requires
  `phil/email-address` 0.1.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-12

### Added

- `Statement`: one version of an accessibility statement, never changed once published — its number, publication,
  `ConformanceTarget`, `ConformanceStatus`, `FeedbackContact`, non-conformities (at most 1 000), alternatives (at most
  50), scope, `Enforcement`, `Evaluation` and organisation —; refused when the status contradicts the
  non-conformities, a criterion lies outside the target or the evaluation follows the publication; `blocking()`,
  `withReason()`, `lastEvaluatedAt()`.
- `ConformanceTarget` and `Standard`: WCAG 2.0, 2.1 and 2.2 at the levels A, AA and AAA of `phil/accessibility-check`,
  the criteria each measures in the order of their numbers, its name and the recommendation of the W3C.
- `ConformanceStatus`: full, partial, non-conformant; `derive()` gives the status the non-conformities support, non-
  conformant beyond half the criteria of the target.
- `NonConformity` and `NonConformityReason`: a success criterion not met, for non-compliance, a disproportionate burden
  or content out of scope — the last not counting against conformance —, with its description, alternative, date of
  fix, occurrences and whether an audit found it; `failedCriteria()`.
- `FeedbackContact`, `Enforcement`, `Evaluation` and `EvaluationMethod`: an email, telephone, page or postal address
  and the days to answer; the procedure, the authority and its page; the moment, method, pages and report of the last
  evaluation.
- `LocalizedText`: a plain text per language tag, up to 32 languages and 10 000 characters, found by locale, primary
  language, fallback, then first; `Address`: an `https://` address or a path of the site, nothing else, the address
  read by `phil/url`: an international host accepted, user information, an IP address, `localhost` and a single name
  refused.
- `StatementReader` and `Statement::toArray()`: a statement as plain data or JSON (1 MiB, 16 levels) and back, every
  key checked, defaults of WCAG 2.2 AA and the derived status, moments as a date or a date and time with its offset.
- `StatementGenerator`: the next version from the current one and an audit — the non-conformities written by hand
  kept, those of the previous audit replaced by one per criterion of the target failed at the minimum severity, with
  their occurrences and what was written of them, the status derived and the evaluation of the audit.
- `Audit\AuditResult`, `Audit\AuditedPage` and `Contract\AuditSource`: the latest audit of the content, its pages and
  their reports, and the port that gives it.
- `Audit\ReportReader`: the JSON reports of `phil/accessibility-check` read back to `Report`s, within 5 MiB, 8 levels
  and 50 000 entries.
- `CriterionTitles::french()` and `data/wcag-2.2-success-criteria.fr.json`: the French titles of the success criteria
  of WCAG 2.2 from the W3C Authorized Translation, under the W3C Document License, credited in `data/NOTICE.md`.
- `Exception\AccessibilityStatementException`, `InvalidStatement` with a reason key, and `InvalidReport`.
- Fuzz targets `statement-reader` and `report-reader`.
