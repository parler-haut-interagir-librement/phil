# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/newsletter-archive-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.7-alpha.

### Security

- Requires `phil/newsletter-bundle` 0.11.0-alpha, its latest security release; earlier versions are no longer accepted.
  Run its migration, which adds columns and indexes.

### Fixed

- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.1.6-alpha - 2026-12-29

**When upgrading**: nothing to run on MySQL or PostgreSQL, where the indexes are already there under the same names. If
a migration that dropped them ran on MySQL, remove the duplicates written since, then the next diff adds them back. On
SQLite, the next diff writes one migration that rebuilds the table with its rows; until it runs, the former constraints
still refuse the duplicates.

### Security

- Requires `phil/newsletter-bundle` 0.10, and no longer accepts the versions before it, where MySQL took two addresses
  that differ by an accent for one. Run its migration on MySQL and MariaDB.
- Refuses `phil/slug-bundle` before 0.3.0-alpha when installed, where MySQL mixed the histories of two subjects; earlier
  versions are no longer accepted.

### Fixed

- `doctrine:migrations:diff` no longer writes a migration that drops the unique indexes that keep a slug and a link to
  one issue, `phil_newsletter_archive_slug` and `phil_newsletter_archive_link`: every diff after the first did, and that
  migration removed them on MySQL and failed on PostgreSQL. The tables now declare them as unique indexes, which is how
  Doctrine reads them back.

## 0.1.5-alpha - 2026-12-26

### Security

- Refuses `phil/social-cards` before 0.1.4-alpha, its latest security release, when installed; earlier versions are no
  longer accepted.
- Requires `phil/newsletter-bundle` 0.9, which refuses the lists of a site without a `base_url` instead of linking their
  messages to the host of the router; earlier versions are no longer accepted.
- Requires `phil/markup` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.4-alpha - 2026-12-22

### Changed

- A test holds the page of the archive to its number of queries, so that no query is added for each row. The
  development requirements take `phil/dev-tools`, whose `QueryBudget` counts them.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.
- Requires `phil/newsletter-bundle` 0.8.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-18

### Changed

- The package is now called `phil/newsletter-archive-bundle`, as its class `PhilNewsletterArchiveBundle` and its
  type `symfony-bundle` say: its namespace is `Phil\NewsletterArchiveBundle\`. `phil/newsletter-archive` is no longer
  released; there is no alias.
- Requires `phil/markup` 0.4, the minor version published on 2026-12-15, and no earlier one.
- Requires `phil/newsletter-bundle` 0.6, the minor version published on 2026-12-11, and no earlier one.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/serializer` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/serializer` `CVE-2026-149609` (high), `CVE-2026-149611` (high),
  `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high), `CVE-2026-149615` and `CVE-2026-149636`.
- Requires `phil/markup` 0.4.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/newsletter-bundle` 0.7.0-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/markup` 0.3.2-alpha, which bounds the size of the tables it renders; earlier versions are no longer
  accepted.
- Requires `phil/newsletter-bundle` 0.5.2-alpha, which no longer accepts the versions of `phil/markup` before its
  security fix; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-12-01

### Changed

- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the pages read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.
- The archive reads `?page=` into `PageQuery` with `#[MapQueryString]` and `skip_invalid_attributes`: a value that is
  not a whole number (`?page=abc`, `?page=0`, `?page=-3`) shows the first page, whose canonical address is the archive's
  own, instead of answering 404; a page above 1 000 reads as the 1 000th, and a page past the last still answers 404.

### Security

- Requires `phil/newsletter-bundle` 0.5, the minor version published on 2026-12-01: 0.4.0-alpha and earlier, whose
  sandbox let a template read the public properties of an object of the context until 0.4.1-alpha, are no longer
  accepted.

## 0.1.0-alpha - 2026-11-24

### Added

- `PhilNewsletterArchiveBundle`, a Symfony bundle on `phil/newsletter-bundle` 0.3 or later, and its configuration:
  `enabled`, `connection`, `page_size`, `slugger` and `slug_max_length`.
- `ArchivedIssue`: the web version of one sent campaign, its subject, preheader, list, tags and slug, published,
  shared by a link, or both; `unpublish()` withdraws both. `Tag`, `ArchiveFilter`, `IssuePage`, the port
  `ArchiveRepository`, `NewsletterArchiveException` and `InvalidArchiveValue`.
- `Archive`: `publish()`, `unpublish()`, `share()`, `revokeLink()` and `retag()`; only a sent campaign is archived, and
  only when an editor says so, `NotArchivable` otherwise. A slug made from the subject by a `phil/slug` slugger, set
  apart by `-2`, `-3`…, kept once given.
- Links by opaque tokens of 32 random bytes, of which the archive keeps the SHA-256 alone: `LinkTokens`; sharing again
  replaces the link.
- `NeutralWebVersion`, behind the port `WebVersionRenderer`: the web version rendered with neutral data in place of
  the subscriber's, without unsubscription or preference link, token, tracked link, tracking pixel or hidden element,
  purified by `phil/markup`, frozen at publication. Erasing a subscriber leaves the archive as it is.
- `ArchiveReader`, and `IssueFeed` with `FeedItem`, the latest published issues for a feed; the port `IssueUrls` and
  `RouterIssueUrls`.
- `DbalArchiveRepository`, `ArchiveSchema` on the tables `phil_newsletter_archive` and `phil_newsletter_archive_tag`,
  instants in `datetime_utc_immutable`, and `ArchiveSchemaListener` for the ORM.
- The pages: the list, a page at a time, filtered by list and by tag; an issue at its slug, with its canonical address
  and Open Graph data; a shared issue, never cached nor indexed, without `Referer`; 404 for what is not public. Their Twig
  templates and their texts in English and French.
- The command `phil:newsletter-archive`: publish, unpublish, share, revoke and retag.
- The Flex recipe, in `recipe/0.1`.
- The fuzz target of the link tokens.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
