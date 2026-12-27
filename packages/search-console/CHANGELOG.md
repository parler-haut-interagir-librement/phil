# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/search-console` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## 0.1.1-alpha - 2026-12-26

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

## 0.1.0-alpha - 2026-12-18

### Added

- `SearchConsoleClient`, a reader of the Search Console API through phil/safe-http: `sites()` lists the properties of
  the account with their `PermissionLevel`; `searchAnalytics()` reads one page of a report; `rows()` reads page after
  page up to `$maxRows`, 50,000 by default; `sitemaps()` lists the sitemaps of a property or of an index;
  `inspect()` reads what the index knows of one address of the property.
- `Property`: a domain property or an address prefix, read by phil/url, and `covers()` for the addresses under it.
- `SearchAnalyticsQuery`, `DateRange`, `Filter` and the enumerations `Dimension`, `SearchType`, `FilterOperator`,
  `Aggregation` and `DataState`: queries checked before they are sent — each dimension once, 20 filters, no filter on
  the date nor the hour, the hour only by the hour, 1 to 25,000 rows — and days counted in the time of the Pacific
  coast.
- `SearchAnalyticsReport` and `Row`: keys by dimension kept as Google gives them, and the rows of the days or hours
  Google has not closed marked provisional.
- `Sitemap`, `SitemapContent`, `UrlInspection` and `CrawlBlock`: the states of a sitemap, the index status of an
  address, and the rule that keeps a page out — robots.txt, a meta tag or a header — explained.
- `GoogleTokens` with `ServiceAccount` (an RS256 assertion, RFC 7523, `webmasters.readonly` only, domain-wide
  delegation) or `RefreshToken`, tokens kept until a minute before they expire, read on the PSR-20 clock it is given; `StaticAccessToken`; a key whose
  `token_uri` is not Google's refused; keys, secrets and tokens never shown nor serialized.
- The exceptions `InvalidQuery`, `InvalidCredentials`, `TokenRefused`, `RequestFailed`, `Unreachable` and
  `UnreadableAnswer`, all `SearchConsoleException`.
- The fuzz target `search-console-answers`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.
- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.
