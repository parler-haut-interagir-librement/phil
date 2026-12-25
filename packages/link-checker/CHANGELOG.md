# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/link-checker` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- The words of an image were read again for each candidate of its `srcset`, and those of links nested in one another for
  each link around them: a page of 500 KB took 12 seconds, one of 4 MB more than 30. They are read once for each element,
  and within twice `maxBytes` for a content, counted by the node and by the byte; past it, the extraction stops and says
  it was truncated (audit P-96).

## 0.2.0-alpha - 2026-12-22

### Added

- A 429 or a 503 that says when to come back with `Retry-After`, in seconds or as a date, postpones the next request to
  its host: `HostThrottle` gains `postpone()`, which `IntervalThrottle` honours for `MAX_POSTPONEMENT` seconds at most,
  and the reason of the result to review says the delay. The probe takes a clock for the dates.
- A `srcset` candidate the browser discards, its descriptors not valid (`0w`, `2x 640w`, a word), is reported invalid
  with that reason instead of being requested.
- `ContentLinks` and `LinkReport` carry the plan of the site that listed the page, `$sitemap`, written in the text and
  JSON reports.
- The status `Skipped`, for an address not requested by choice: a rule of its host's robots.txt excludes it, through
  the new port `RobotsPolicy` and its `Robots\RobotsTxtPolicy` (RFC 9309, `Robots\RobotsRules`), the reason quoting
  the rule; or its host gave the `$samplePerHost` addresses of its sample already in the batch. `LinkReport` lists them
  with `skipped()` and counts them in its summary.

## 0.1.4-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

## 0.1.3-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- Requires `symfony/http-client` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/http-client` `CVE-2026-151740` (high),
  `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`, `CVE-2026-149652`, `CVE-2026-151737`,
  `CVE-2026-151741` and `CVE-2026-149626`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.2-alpha - 2026-12-11

### Changed

- Requires `phil/safe-http` 0.3.0-alpha and `phil/url` 0.1.6-alpha, released beside this version; earlier versions are
  no longer accepted.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.
- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-11-24

### Added

- `LinkExtractor`: the links of an HTML content — `a[href]`, `img[src]` and `srcset`, `link[href]`, `iframe[src]`,
  `source` — read by `Dom\HTMLDocument` in document order, resolved against the page or its first `<base href>` by the
  WHATWG URL Standard and read by phil/url; other schemes, empty links and `preconnect` left out; addresses that cannot
  be parsed kept as invalid, those that are not public as refused; the words of each link on one line; bounded by
  bytes and by links, with `ExtractedLinks::$truncated`.
- `UrlNormalizer`: the deduplication key without the fragment, the query sorted by name only with `sortQuery`.
- `HttpLinkProbe` over phil/safe-http: `HEAD`, then a `GET` that reads no body after 405 or 501, or a `GET` that
  reads the HTML of an internal page; the private networks refused; redirects followed within the limits, permanent
  only when every one is 301 or 308; 404 and 410 and unknown hosts dead; anything else to review, with a short reason;
  the `User-Agent` `PhilLinkChecker/0.1`, set by the limits.
- `HostThrottle` and `IntervalThrottle`: a pace per host on a Symfony clock, bounded in hosts, resettable.
- `LinkChecker`: every address checked once per batch, results kept in a Symfony cache by an xxh128 key, a result to
  review for a shorter lifetime; the anchors of the content itself and of the site's pages looked for by `id` and
  `a[name]`, through `InternalPages` without a request or over HTTP, never judged on a page read in part; batches by
  `check(iterable)`.
- `LinkReport` and `CheckedLink`: the links of a content with their place, status, code, target and reason, sorted into
  broken, to review, redirected and refused, rendered as text and as JSON.
- The `LinkProbe`, `InternalPages` and `DeadLinkFixer` ports, and `InvalidOption` under `LinkCheckerException`.
- The fuzz target `extract`, the benchmark `ExtractBench`, and the documentation in `doc/`: installation, checking,
  extension points, continuous integration with lychee, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
