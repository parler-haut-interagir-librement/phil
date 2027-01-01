# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/legal-notices` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

Keep one writing per locale in the texts of an application, `fr_CA` or `fr-CA`: a version, a retention label or a consent
category that has both is now refused.

### Added

- A version keeps the values it was published with: `values`, the last argument of `LegalDocumentVersion`, replaces those
  of today in its text. `LegalNotices::frozen()` gives a version with the values of today written in it, `unfrozen()`
  lists the versions replaced or withdrawn that still show them, `LegalDocumentVersion::withValues()` changes them, and
  `DocumentHistory::isPast()` tells a version replaced or withdrawn.
- The locale of a text shown: `bodyLocale()` and `summaryLocale()` of a version, `bodyLocale()` of `LegalNotices`,
  `labelLocale()` and `descriptionLocale()` of a consent category, `Locales::pickLocale()`, and `Locales::covers()`,
  whether a text is in the language asked for.

### Fixed

- A text given twice for a locale, as `fr-CA` and `fr_CA`, is refused with the reason `duplicate_locale`; the last one
  replaced the other without a word.
- The values filled into a body shown in another language than the one asked for are in the language of that body: an
  English policy on a French page said "2 ans".

## 0.2.2-alpha - 2026-12-29

### Fixed

- A locale written with a hyphen, such as `fr-CA`, was looked for as it was: the durations came out in English, and the
  bodies, summaries, labels and consent categories in the fallback language. `Locales::find()` and `Locales::language()`
  now read `-` as `_`, as `Locales::check()` does.

## 0.2.1-alpha - 2026-12-16

### Security

- Requires `phil/email-address` 0.1.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.0-alpha - 2026-12-11

### Added

- `BackupRotation`: the rotation of a site's backups — the last backups, the most recent one of each of the latest days,
  weeks and months, taken every `interval` (`P1D`) — and the longest a backup is kept, as an ISO 8601 duration: each
  rule keeps its backups at most one period apart, its own or the interval when backups are rarer, and the longest rule
  is the period, an upper bound. `retention()` gives the line of the privacy policy: fixed, or with no set end when the
  rotation removes no backup. See [Backups](doc/reference.md#backups).
- `ChainedRetentionDurations`: the periods of several `RetentionDurations`, source after source, two periods of the
  same identifier refused with the reason `duplicate_retention`.

### Changed

- The alias of the `main` branch is `0.2.x-dev`, the minor version these changes open, so that the packages that
  require 0.2 install beside the main branch.

## 0.1.1-alpha - 2026-12-08

### Security

- The `contact_email` of a `SiteIdentity` is checked by `phil/email-address` instead of PHP's `FILTER_VALIDATE_EMAIL`,
  as in the other PHIL packages: an address whose domain is in another script, `vie-privee@exemple.québec`, is accepted;
  a quoted part before the @ and an IP address for a domain are refused. Requires `phil/email-address` 0.1.

## 0.1.0-alpha - 2026-11-12

### Added

- `DocumentType` — the legal notice and the privacy policy — with the fields of the identity each one requires, and
  `Field`, the fields a site gives: publisher, form, address and registration, director of publication, contact,
  host and privacy officer.
- `SiteIdentity`: the fields of a site, trimmed, checked — one line but for the addresses, 1,000 bytes at most, an
  e-mail address for the contact — and the fields a document lacks.
- `LegalDocumentVersion`: a version with its number, its body in each locale and its format, its effective date, its
  `PublicationState` — draft, published, withdrawn — and its publication date, a summary of the changes; published and
  withdrawn as new values; a body found for a locale, its language, a fallback.
- `DocumentHistory`: the versions of a document by number, the one in force at a moment, the next one to take effect,
  the versions the public sees and a public version by number.
- `RetentionDuration` and `RetentionKind`: a retention period — fixed as an ISO 8601 duration, until an event, with no
  set end, not set yet — and what it keeps, in each locale; `DurationWords`, the periods in words in English and French.
- `ConsentCategory`: a category of cookies, necessary or not, its name and description in each locale, its cookies.
- `Placeholders`: `${field}`, `${version}`, `${effective_date}`, `${retention.<id>}` and `${consent.<key>}` filled
  into the HTML of a body, escaped, and the placeholders without a value; `${…}` passes through every format of
  phil/markup, the wiki formats included.
- `Placeholders::fill()` fills a value into the text nodes of the HTML only, read by the HTML5 parser of the DOM
  extension: a placeholder in a tag — an `href`, a `src` —, a comment, a template or a `<script>` or `<style>` is
  left as written, so that no value makes a `javascript:` link; `misplaced()` lists them and `LegalNotices::check()`
  reports each one as `misplaced_placeholder`.
- `PlainTextBody`, the renderer of the `text` format.
- `LegalNotices`: the history and the version in force of a document, its body rendered with its placeholders, the
  retention periods and consent categories, the versions published in a span of time, and `check()`, the `Problem`s of
  the public documents.
- The ports `DocumentSource`, `BodyRenderer`, `RetentionDurations` and `ConsentCategories`; the event
  `DocumentPublished`; `InvalidLegalNotice`.
- The fuzz targets of the placeholders and of the durations.
- The documentation in `doc/`, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
