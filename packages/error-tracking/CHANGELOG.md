# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/error-tracking` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.1-alpha.

### Changed

- An invalid byte of a text becomes `U+FFFD` rather than `?`. A group whose message or file held one changes
  fingerprint once, and so does a group whose message held an e-mail address with an accent.

### Security

- `Scrubber` filters an e-mail address with accents or in another alphabet, whole. `andré@example.net` and
  `joe@exämple.com` were kept, and only the end of `élodie@example.net` was filtered. The accents are also read when
  JSON escapes them, when an address of the web encodes them, and when the text is not valid UTF-8. The events and
  groups already kept hold those addresses until they are purged.

## 0.2.0-alpha - 2026-12-26

See [Upgrade](UPGRADE.md).

### Added

- `RequestSummary` takes the names of the headers to keep beside `RequestSummary::DEFAULT_HEADERS`.
- `ErrorGroup::regressesOn()` tells whether an event brings a resolved group back.

### Changed

- **Break**: `ErrorStore` has two more methods. `addEvent()` counts an event of a known group from what the store
  holds, and `saveStatus()` writes the decision of an administration page alone.
- **Break**: `RequestSummary` keeps the headers of `RequestSummary::DEFAULT_HEADERS` only, and those the caller names.
  The other headers no longer appear in the events.
- The groups of the browsers' errors whose frames held the address of a page change fingerprint once.

### Fixed

- A group resolved or ignored while an event of it was being captured went back to its former status. Two events that
  race no longer lose a count, nor alert twice of one regression.
- A tag that is `NAN` or an infinity is kept as its text: no store could write it as JSON.

### Security

- `Scrubber` filters the file of a frame that is an address, as it filters the address of the request. The token of a
  declared path prefix stayed in the frames, the culprit and the alert of an error raised by a script written in the
  page. The groups already kept hold those tokens until they are purged.
- The headers a proxy, an access service or a script adds are no longer kept: `Fly-Client-IP`, `X-Azure-ClientIP`,
  `DO-Connecting-IP` and `X-Vercel-Forwarded-For` held the raw address of the client, `Cf-Access-Jwt-Assertion`,
  `X-Goog-IAP-JWT-Assertion` and `X-Amzn-Oidc-Data` a token, `HX-Current-URL` and `X-Original-URL` the address of the
  page. The fix of 0.1.1-alpha covered some names only. The events already kept hold them until they are purged.
- `Scrubber` filters a named header that holds an address or a path as an address, and the names that contain `jwt`,
  `assertion`, `oidc`, `access-key` or `access_key`.
- `Scrubber` filters an e-mail address whose `@` is written `%40`.
- `Scrubber` filters a secret written as PHP writes an array (`'password' => 'abc'`) or in escaped JSON, and a quoted
  value whole: what followed its first space was kept.

## 0.1.3-alpha - 2026-12-15

### Changed

- `RequestSummary::anonymized()` is documented as a technique, not a status: the address it keeps, beside the time, the
  route and the headers of an event, stays personal information.

### Security

- `Scrubber` filters the whole credentials of an address, with or without a password, up to the last `@` of its
  authority: a token alone in the user name (`https://ghp_token@localhost/`), or one with characters an e-mail address
  does not take (`https://t~k!n@example.com/`), was kept in the message, the address and the headers of an event, and
  so in the store and on the pages that show it.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/ip-anonymizer` 0.1.1-alpha, which no longer lets the IPv4 address of a client through a 6to4, Teredo or
  NAT64 address; earlier versions are no longer accepted.

## 0.1.1-alpha - 2026-11-20

### Fixed

- `RequestSummary` drops the headers through which proxies pass on the client's raw address — `Forwarded`,
  `X-Forwarded-For`, `X-Real-IP`, `CF-Connecting-IP`, `True-Client-IP`, `X-Client-IP` and the others of
  `CLIENT_ADDRESS_HEADERS` —, which kept the address that `anonymized()` truncates.
- `Scrubber` filters the `Referer` and `Origin` headers as addresses, every value of their query filtered and their
  fragment dropped, where it filtered their sensitive pairs only.
- `Scrubber` takes token path prefixes, such as `/reset-password/reset/`, and filters the segment that follows each in
  the request's address, in `Referer` and in `Origin`; a token in the path survived the filtering of the query.
  A malformed prefix throws `InvalidOption`.

## 0.1.0-alpha - 2026-11-13

### Added

- `ErrorEvent`: an identifier, an instant, a `Source`, a `Severity`, a chain of `ExceptionRecord` with their `Frame`s,
  a release, an environment, a `RequestSummary` and tags, every text bounded; `title()`, `culprit()`, `with()`,
  `toArray()` and `fromArray()`.
- `Frame`: a file relative to the project, a line, a function with the paths and lines of closures and anonymous
  classes removed, whether it is the application's; the arguments of a call are never kept.
- `RequestSummary`: method, address, route and headers by lower-case name, bounded; `anonymized()` keeps the client's
  address only as a `phil/ip-anonymizer` strategy leaves it.
- `EventFactory`: events from a throwable and its previous ones, or from a message and frames, dated by a PSR-20
  clock, marked with the release and environment, chains and traces bounded.
- `MessageNormalizer` and `Fingerprinter`: the SHA-256 of each exception's type, message without its variable values,
  and file and function of its first ten frames of the application.
- `Scrubber`: sensitive headers and tags, every value of the query, e-mail addresses, credentials of an address,
  `Bearer` and `Basic` tokens and sensitive `name=value` pairs filtered; fields of the application added by name.
- `Sampler`, a share of the events drawn at random; `CaptureThrottle`, the port that bounds the events of a key.
- `GroupStatus`, `Occurrence` and `ErrorGroup`: open, resolved on the last release seen, ignored, regressed when seen
  on another release; first events and regressions alert.
- `ErrorStore` and `GroupAlerter`, the ports of the groups and of the alerts; `ErrorTracker` and its `Capture`.
- `ErrorTrackingException`, implemented by `InvalidEvent` and `InvalidOption`.
- The benchmarks of the fingerprint, the normalizer and the scrubber.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
