# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/feed-import` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.2-alpha.

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.
- The development requirements name `phil/bench`, which runs the benchmarks.

### Security

- Requires `phil/markup` 0.6.0-alpha, its latest security release; earlier versions are no longer accepted.
- The entities of a feed written in UTF-16 or UTF-32 are refused too: they escaped the check, which looks for
  `<!ENTITY` in the bytes, and an entity of 100 KB named 5,000 times gave 500 MB of text. A feed in UTF-16 without an
  internal document type is still read.

## 0.1.1-alpha - 2026-12-22

### Fixed

- The interval of a source and the delay its server asks for last the time set around a change of time, when the clock
  runs in a timezone that has one: it was an hour off.

## 0.1.0-alpha - 2026-12-18

### Added

- `HttpFeedFetcher::create()` and `FeedLocator::create()` take `resolve`, fixed addresses for host names, which
  `SafeHttpClient` still checks against the private networks.
- `Feed\FeedReader`: RSS 2.0 (and 0.91, 0.92), RSS 1.0 (and 0.90) and Atom 1.0, each element found by its namespace; a
  feed refused whole past its bytes, when it declares an entity or an internal document type, when it is not well-formed
  or not a feed; the network never read; titles, authors and categories as plain text on one line, cut; summaries and
  contents as HTML, Atom text constructs escaped or serialised; addresses resolved against `xml:base` and the address
  read, kept only when public; dates of RFC 3339, the W3C profile of ISO 8601 and RFC 822 read into UTC; entries past
  the bound left unread and the feed marked truncated; an empty entry, or one whose HTML passes its bytes, rejected.
- `Feed\ReaderLimits`, `Feed`, `FeedEntry` with its `key()` (identifier, then link, then digest) and `fingerprint()`,
  `Enclosure`, `RejectedEntry` and `FeedFormat`.
- `Source\FeedSource`, `feed://` and `feed:` addresses read as the web address they stand for; `Source\FeedFetcher`
  and `HttpFeedFetcher`, through `phil/safe-http`: conditional reads by `ETag` and `Last-Modified`, the address that
  answered as the base, `Retry-After` in seconds passed on with a `429` or a `503`, failures that show an address by its
  origin alone; `FetchValidators`, `Fetched` and `FailureKind`.
- `Html\EntryHtml`: the HTML of an entry parsed by PHP's HTML5 parser, its addresses made absolute, `srcset` removed,
  its images turned into links, kept or dropped by `ImagePolicy`, then purified by the `HtmlPurifier` of `phil/markup`,
  at `forum` by default.
- `FeedImporter`: new entries never imported twice, changed entries reported, entries that leave the feed kept as seen,
  duplicates counted once, new entries given oldest first; `refresh()`, `refreshDue()` and `receive()` for a feed a
  WebSub hub pushes; `ImportRules` (`maxNew`, `maxAgeDays`, `maxSeen`), `ImportOutcome`, `EntryDraft` and `WebSubHint`.
- `State\SourceState`, `SourceFailure`, `SourceStateStore` and `RefreshPolicy`: reads spaced out when a feed does not
  change or fails, the feed's `ttl` and a server's `Retry-After` honoured.
- `Discovery\FeedDiscovery` and `FeedLocator`: the feeds a page announces, or the feed an address is, for a person to
  choose from; `DiscoveredFeed`.
- The exceptions `UnreadableFeed`, `SourceUnavailable`, `InvalidSource` and `InvalidLimits`, under
  `Exception\FeedImportException`.
- The fuzz target `feed-import-reader` and the benchmark `FeedImportBench`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.
- Requires `phil/markup` 0.4, `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and
  no earlier ones.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- A long common base no longer multiplies the work of resolving short links (audit P-73): the parsed base is reused
  from one address to the next, a base longer than an address may be (`Url::MAX_LENGTH`) is no base, the Atom reader
  checks a link's relation before resolving it, and it stops at `MAX_LIST` links of a relation and `MAX_LIST`
  enclosures. `Feed::$hubs` now holds at most `MAX_LIST` hubs.
