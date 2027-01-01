# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/url` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Fixed

- `ShownAddress::in()` hides the whole of an address that holds an apostrophe, as `https://example.com/l'agenda?key=…`:
  it stopped there, and left what followed, a key included, in the message or the log.

## 0.3.1-alpha - 2026-12-26

### Changed

- `PublicSuffixList` reads its list almost three times faster — some 2.6 ms instead of 7.4 ms for 10,000 rules —: a rule
  already in its ASCII form, as most are, no longer goes through IDNA. The rules read are the same.
- Benchmarks of the public suffix list, of the detection of a kind, and of the links a page resolves, compares, tags or
  checks before a redirect.
- The development requirements name `phil/bench`, which runs the benchmarks.

## 0.3.0-alpha - 2026-12-18

### Added

- `TrustedRedirects`: where a form may send its visitor once sent — the page's own origin, or an origin the
  application trusts —, the target resolved as the browser resolves `Location`, so that `//evil.example`,
  `/\evil.example`, a tab between the slashes, `javascript:` or `data:` are refused (OWASP ASVS 5.1.5); `trusts()` for
  CORS and `postMessage`.
- `Url::withoutTracking()` and `TrackingParameters`: the campaign parameters `utm_*` and the click identifiers of the
  large networks (`fbclid`, `gclid`, `msclkid`, `mc_eid`…) taken out of an address, our own short list, which an
  application extends with `TrackingParameters::with()`.
- `Url::withCampaign()` and `Campaign`: the site's own links tagged with the five `utm_*` parameters, those already
  there replaced.
- `Url::origin()`: the scheme, the host and the port.
- `PublicSuffixList`: the public suffix and the registrable domain of a host, and `sameSite()`, from the Public Suffix
  List the application keeps up to date; the package ships no copy of it.
- The benchmark `benchImport`, and the cost of normalisation measured on an import (doc `links-and-redirects.md`).

### Changed

- Empty delimiters are tested: a `?` or a `#` alone is dropped, `&&`, `?&`, `?=` and empty path segments are kept as
  written; `withoutTracking()` and `withCampaign()` drop the empty parameters of the query they rewrite.
- Accepts `phil/enums` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.2.0-alpha - 2026-12-15

### Added

- `Url::resolve()`: an address written relative to this one — `images/affiche.jpg`, `/apropos`, `//cdn.example/a.js` —
  resolved as a browser resolves a link, then read as `fromString()` reads an address; a reference longer than 2048
  characters is refused before it is resolved.

## 0.1.6-alpha - 2026-12-08

### Added

- `ShownAddress`: an address as a message or a log shows it, by its origin alone — the scheme, the host and the port
  —, `/…` standing for its user information, path, query and fragment, where a private calendar feed, a signed link or
  a webhook keeps its secret; a root path alone stays, control characters are left out, and the result is cut to 100
  characters. `of()` shows one address, even one `Url` refuses; `in()` shows each address in a text, such as the
  message of a transport error, on one line. The fuzz target `url-shown-addresses` holds them to it.

### Security

- `InvalidUrl` shows an address refused by its origin alone, as `ShownAddress` does: `/…` stands for its user
  information, path, query and fragment, which often hold a token or an e-mail address — the path of a private Google
  Calendar feed holds both —, control characters are left out, and the address is cut to 100 characters, in
  `notOfType()` and `leavesService()` too, which showed it whole.

## 0.1.5-alpha - 2026-11-27

### Changed

- `ext-intl` is no longer required, only suggested: `symfony/polyfill-intl-idn` provides `idn_to_ascii()` and
  `idn_to_utf8()` when it is not loaded. Without `ext-intl`, an international host is converted about 15 times more
  slowly, and `display()` shows it in ASCII, `xn--bcher-kva.example`, since no spoof checker can vouch for its
  letters; with it, nothing changes.
- A host of lowercase ASCII letters, digits and hyphens skips the IDNA conversion: `Url::fromString()` checks it as
  before, a label with hyphens in third and fourth place, `ab--shop.example`, still refused, and `display()` no longer
  runs the spoof checker on it, about three times faster.

## 0.1.4-alpha - 2026-11-15

### Added

- `ServiceUrl` and `ServiceHosts`: the address of a service the application runs beside it, whose host is a name
  without a domain or an IP address — `http://whisper:8080`, `http://10.0.0.5:9200` —, read by
  `ServiceUrl::fromString($text, $hosts)` only for a host the application declares in `ServiceHosts`; any other host
  is refused, a public one included. The other rules of `Url` hold. `resolve()` resolves a reference on the same
  scheme, host and port and refuses one that leaves them; `origin()` gives the scheme, host and port.
  `Url::fromString()` keeps refusing these hosts.
- `InvalidUrl::serviceHost()`, `InvalidUrl::tooManyServiceHosts()`, `InvalidUrl::undeclaredServiceHost()` and
  `InvalidUrl::leavesService()`.
- `doc/service-addresses.md`, and the fuzz target `url-service-addresses`.

### Fixed

- `Url::fromString()` reads an address the same whatever the locale of the process. Under `LC_CTYPE` set to
  `C.UTF-8` or another UTF-8 locale, PCRE took the byte 0xA0 for a space, so an address holding `à`, whose UTF-8 ends
  with that byte, `https://example.com/voilà`, was refused; whitespace is now ASCII whitespace, and every pattern of
  the library names its bytes.

## 0.1.3-alpha - 2026-11-11

### Added

- `Url::fromString($text, allowLocalhost: true)` accepts `localhost` and the names under `.localhost` (RFC 6761), for
  development and tests; an IP address and any other single name stay refused, `http://127.0.0.1/`,
  `http://localhostx/` and `http://intranet/` among them.

### Changed

- By default, a name under `.localhost`, `http://app.localhost/`, is refused like `localhost`: both name the loopback
  address.

## 0.1.2-alpha - 2026-11-11

### Changed

- `Url::fromString()` reads an address as a browser does, on PHP 8.5's URI extension, `Uri\WhatWg\Url`, by the
  WHATWG URL Standard: in the path, a backslash is a slash and the segments `.` and `..` are resolved, written plainly
  or escaped (`%2e`, `%2E`, `.%2e`, `%2e.`); the characters the path, the query or the fragment cannot hold, `<`, `>`,
  `"` and the letters outside ASCII among them, are percent-encoded, each part by its own set of the standard. An
  escape already written stays as written, `%2F` a character of its segment and never a separator. Its own rules
  stay: `http` and `https` only, no user name nor password, an empty one included (`https://@example.com/`), no port
  0, no IP address, the host rules of 0.1.1-alpha. The 2048 characters at most hold for the normalised address too.
  An IPv4 address written short, `http://127.1/`, is named `127.0.0.1` in the message of `InvalidUrl`; a top-level
  domain of digits, `https://shop.123/`, is refused as no web address, not as no host name.
- `Url::display()` shows the escaped letters of the path and the query as letters, `example.com/thé`; an escape of
  ASCII, an invisible character, a space or a control stays escaped.
- `phil/url` requires `ext-uri`, bundled with PHP 8.5.

### Security

- `path`, `segments()` and `equals()` now give the path a browser opens: `https://example.com/docs/../admin`,
  `/docs/%2e%2e/admin` and `/docs\..\admin` have the path `/admin`, so an application that allows paths by their
  prefix, `/docs/`, can no longer be bypassed. `<`, `>` and `"` are percent-encoded in `toString()`.

## 0.1.1-alpha - 2026-11-11

### Fixed

- `Url::fromString()` throws `InvalidUrl`, not ICU's `ValueError`, for a host made only of dots — `https://.`,
  `https://...`, `https://./path` — and refuses a host ending with two dots, `https://example.com../`, whose last
  label is empty; a single trailing dot is still dropped.

## 0.1.0-alpha - 2026-11-11

### Added

- `Url`: `Url::fromString()` refuses a host that is an IP address — a top-level domain of digits — and port 0;
  `Url::display()` shows an international host in its own letters, `bücher.example`, unless ICU's spoof checker finds
  it suspicious, `аpple.com` in Cyrillic, which stays in ASCII.
- `UrlType`, `KnownUrlType`, `TypedUrl` and `UrlTypes`; `KnownUrlType::Mastodon` accepts no address on the domains of
  the other kinds, nor on `medium.com`, `substack.com`, `figma.com`, `vsco.co`, `behance.net`, `ko-fi.com` and
  `buymeacoffee.com`, whose profiles are also written `/@name`.
  `KnownUrlType::Pinterest` accepts only the domains Pinterest holds, never another `pinterest.<tld>`.
  `KnownUrlType::YouTube` accepts `youtube-nocookie.com` too.
- `CookielessVideo`, which turns a YouTube video into its player on `youtube-nocookie.com`, its start time kept, and a
  Vimeo video into its player with `dnt=1`.
- `UrlException` and `InvalidUrl`, with `InvalidUrl::port()`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
