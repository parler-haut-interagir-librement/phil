# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/feed-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.8-alpha.

### Changed

- The development requirements take `phil/content-bundle` 0.6, the minor version released with it, and no earlier one.
- The development requirements accept `phil/content-bundle` 0.7, the minor version its main branch opens, as well as
  0.6.

### Fixed

- A page number of the query string too large for an integer, `?page=99999999999999999999`, reads as the furthest page
  again: the Serializer of Symfony 8.2.3 refuses it, and the first page was shown.

## 0.1.7-alpha - 2026-12-26

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

## 0.1.6-alpha - 2026-12-22

### Changed

- The development requirements take `phil/content-bundle` 0.5, the minor version published on 2026-12-18, and no earlier
  one.

### Security

- Requires `twig/twig` 3.32.1: the security release of Twig of 2026-12-21 fixes the advisories on the earlier versions,
  which are no longer accepted. The advisories fixed: `CVE-2026-156287` (high), `CVE-2026-156288`, `CVE-2026-156285` and
  `CVE-2026-156286`.

## 0.1.5-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

## 0.1.4-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing` and `symfony/serializer` 8.2.2: the
  security releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted.
  The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726`
  (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`,
  `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`,
  `CVE-2026-149620` and `CVE-2026-149621`; `symfony/serializer` `CVE-2026-149609` (high), `CVE-2026-149611` (high),
  `CVE-2026-149613` (high), `CVE-2026-149614` (high), `CVE-2026-151725` (high), `CVE-2026-149615` and `CVE-2026-149636`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-15

### Security

- A content feed no longer shows the HTML body of its contents unless the application decides it (audit P-7): the
  feed is public and cached by shared caches, whatever the content's page asks of its readers. The new `syndication`
  of a content feed is `summary` by default — the title, the summary, the address and the date —, `full` to add the
  body, or the id of a service implementing `SyndicationPolicy`, which decides for each content: `Excluded`,
  `Summary` or `Full`. A feed that showed the bodies sets `syndication: full` to keep them.
- Requires `phil/safe-http` 0.5.0-alpha, released beside this version with its security fixes (credentials kept on the
  first origin across redirects, host lookup bounded by the timeout); earlier versions are no longer accepted. A host
  that resolves to no address now fails as unreachable rather than refused.

### Changed

- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.1.2-alpha - 2026-12-11

### Changed

- Requires `phil/safe-http` 0.3.0-alpha and `phil/url` 0.1.6-alpha, released beside this version; earlier versions are
  no longer accepted.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.1-alpha - 2026-12-01

### Changed

- The development requirements accept `phil/content-bundle` 0.4, the minor version of its main branch and no earlier
  one, so that the package installs on its own beside that bundle.
- Requires `symfony/serializer`, `symfony/property-access` and `symfony/property-info` 8.2: the feeds read their query
  string with `#[MapQueryString]`, and need the Serializer of FrameworkBundle, on whenever `symfony/serializer` is
  installed.
- A feed reads `?page=` into `PageQuery` with `#[MapQueryString]` and `skip_invalid_attributes`: `?page=1` and a value
  that is not a whole number (`?page=abc`, `?page=0`, `?page[]=2`) serve the first page instead of answering 404, a page
  above 1 000 reads as the 1 000th, and a page past the last still answers 404.

### Security

- Requires `phil/publishing` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own dependencies;
  earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-24

### Added

- `FeedSource`, the port of a feed: a name, a channel read without the entries, the entries of a page — at most the
  limit, the most recent first, an extra one meaning an older page — and the pages of `phil/publishing` it lists.
- The value objects of a feed — `Channel`, `FeedItem`, `Author`, `Category`, `Attachment`, `FeedQuery`, `FeedPage`,
  `Feed`, `FeedLinks` — checked when built: UTF-8, bounded texts, an absolute IRI as identifier, BCP 47 languages, at
  most 500 entries; `InvalidFeed` otherwise.
- Atom (RFC 4287), RSS 2.0 and JSON Feed 1.1 writers from the same feed, the XML by `XMLWriter`: escaped HTML content,
  dates in UTC — RFC 3339, RFC 822 for RSS —, attachments, categories, authors, the self and hub links, the pages of
  RFC 5005, and the characters XML cannot hold dropped.
- `/feeds/{name}.{format}` and `?page=`: the media type of each format, `X-Content-Type-Options: nosniff`, an `ETag`
  from the fingerprint of the feed, the latest change as `Last-Modified`, a `304` before the feed is written, cache
  headers set by `phil_feed.cache`, and a `404` for an unknown feed, format or page.
- `phil_feed_links()`, the `<link rel="alternate">` of the feeds of a page, by name and format.
- WebSub announcements: on `PagePublished` and `PageRetired`, an `AnnounceFeedUpdate` naming the feed alone; its
  handler tells each configured hub through `phil/safe-http`, refuses a private hub for good and hands the other
  failures back to Messenger. Off without a hub.
- Content feeds of `phil/content-bundle` under `phil_feed.content`: the published, indexable contents of a kind in a
  locale, named by their address or by a `tag:` URI.
- The configuration `phil_feed`: `limit`, `formats`, `allow_localhost`, `cache`, `websub`, `content`.
- A Flex recipe in `recipe/0.1`, a fuzz target of the writers, and the documentation in `doc/`, one file per topic,
  indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
