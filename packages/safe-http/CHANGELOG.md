# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/safe-http` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.6.0-alpha.

### Added

- `HtmlGuard::accepts()` says whether the page of another site can be given to the HTML5 parser of PHP, before any tree
  is built: one pass over its tags counts the memory and the steps the tree would take at most, 64 MiB by default.
  A page of 9 KiB that leaves 250 formatting elements open takes 180 MiB, and kills the process that reads it; 1 MiB of
  nested elements or of attributes takes minutes. The packages that read the pages of other sites ask it first.

### Changed

- `Retries` also sends an `OPTIONS` request again: it is idempotent (RFC 9110 § 9.2.2), as the other methods retried.

## 0.5.2-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

## 0.5.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-client` and `symfony/http-foundation` 8.2.2: the security releases of Symfony of 2026-12-16 fix
  the advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-client`
  `CVE-2026-151740` (high), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` and `CVE-2026-149626`; `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`.

## 0.5.0-alpha - 2026-12-15

### Security

- A redirect to another origin no longer carries the credentials the decorated client sets by default: its
  `Authorization` and `Cookie` headers, `auth_basic`, `auth_bearer` and `auth_ntlm` stay on the scheme, host and port of
  the first address, as the request's own headers already did (audit P-8). The installation guide builds the transport
  of `SafeHttpClient` itself, rather than the application's `http_client`, which may set credentials for every request.
- The lookup of a host now counts against the whole duration: each host is resolved by a `HostResolver` before its
  request, with the time that remains, its address is checked against the private networks and pinned for the
  connection, and a lookup that uses up the whole duration ends the read before any connection (audit P-18).

### Added

- `HostResolver`, `SystemResolver` and the `resolver` argument of `SafeHttpClient`: the system's resolver by default,
  or one that stops at the timeout it is given.
- `FetchFailed::unresolved()`, thrown when a host resolves to no address.

### Changed

- A host that resolves to no address throws `FetchFailed`, where it threw `RefusedAddress`.
- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.4.0-alpha - 2026-12-11

### Added

- `Retries` and the `retries` argument of `SafeHttpClient`: a request that fails is sent again, at most twice, after a
  transport error or an answer of `429`, `502`, `503` or `504`. Only `GET`, `HEAD`, `PUT` and `DELETE` are retried, or
  a request that carries an `Idempotency-Key`. The wait is drawn at random up to an exponential backoff, or read from
  the `Retry-After` of a `429` or a `503`, in seconds or as a date; a wait that would end past the whole duration of
  the read ends the retries, and the last answer or error is the one returned. Off by default.
- The fuzz target `safe-http-retry-after`: any `Retry-After` gives a finite wait from 0 seconds, never an exception.
- The `clock` argument of `SafeHttpClient`, a clock of `symfony/clock` that waits between two attempts and dates a
  `Retry-After`, and `random`, the `Randomizer` of the backoff.
- A test that the redirects are still followed here, each one guarded and counted against the limits, when the client
  `SafeHttpClient` decorates sets its own `max_redirects`: from Symfony 8.2.1, `NoPrivateNetworkHttpClient` follows up
  to that count when a request sets none, and every request of `SafeHttpClient` sets `0`.
- A test that a body read up to the stop mark of its rule cancels its response, as a body past the limits does.

### Changed

- `phil/safe-http` requires `symfony/clock`.
- The alias of the `main` branch is `0.4.x-dev`, the minor version these changes open, so that the packages that
  require 0.4 install beside the main branch.

## 0.3.0-alpha - 2026-12-08

### Added

- `RequestBody::read($request, $maxBytes)`: the body of a request another site sends — a webhook, a notification, a
  pushed token —, read to a ceiling before anything verifies it. A `Content-Length` of digits that declares more than
  the ceiling is refused before a byte is read, compared as text so that no length is too long; the stream is then read
  to one byte past the ceiling and no further, whatever the header said, absent, false or replaced by a chunked
  transfer. The ceiling lies between 1 byte and `Limits::MAX_BYTES`.
- `RequestBodyTooLarge`, with the ceiling the body passed in `$maxBytes`; its message never holds a byte of the body.
- The fuzz target `safe-http-request-body`: any ceiling, `Content-Length` and body give the body itself or
  `RequestBodyTooLarge`, never another exception.
- Reading the body of a request within bounds, in `doc/request-body.md`.

### Changed

- The branch alias of `main` is `0.3.x-dev`, the minor version `RequestBody` opens, so that the packages that require
  0.3 install beside the main branch.

### Security

- The messages of `FetchFailed`, `RefusedAddress`, `RefusedRedirect` and `TooManyRedirects`, and the addresses of a
  transport error added to them, show an address by its origin alone, `/…` standing for its user information, path,
  query and fragment, where they kept its path: a private Google Calendar feed holds an e-mail address and a token
  there. Requires `phil/url` 0.1.6-alpha, whose `ShownAddress` shows them so; earlier versions are no longer accepted.

## 0.2.5-alpha - 2026-12-01

### Security

- Requires `phil/url` 0.1.2-alpha, which reads a path as a browser opens it, so that `..` and its encodings no longer
  get past an allowed prefix; earlier versions are no longer accepted.

## 0.2.4-alpha - 2026-11-29

### Security

- The messages of `FetchFailed`, `RefusedAddress`, `RefusedRedirect` and `TooManyRedirects` show an address without
  its user information (`…@`), its query and its fragment (`?…`), where a calendar feed, a signed link or a webhook
  keeps its secret. The message of a transport error is added with its addresses shown the same way, and that error
  is no longer the previous exception of `FetchFailed::transport()` and `RefusedAddress::privateNetwork()`: the HTTP
  client writes the whole address in it, which a log or a failed message would keep.

## 0.2.3-alpha - 2026-11-27

### Security

- A redirect from an HTTPS address to an HTTP one is refused with `RefusedAddress::downgrade()`, whatever its status
  (`301`, `302`, `303`, `307`, `308`) and its host: the headers, the body a `307` or a `308` sends again, and the answer
  would travel in clear text, where they can be read or changed. A redirect from HTTP to HTTPS, or one that keeps its
  scheme, is still followed.

## 0.2.2-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`symfony/http-client-contracts` 3.8, `symfony/service-contracts` 3.8).

## 0.2.1-alpha - 2026-11-15

### Added

- `SafeHttpClient::send($method, $url, $headers, $body, $rule)`: a request of any method, with its headers and body,
  under the guards of `get()` — every address checked, the private networks refused, the time, the redirects and the
  bytes of the answer bounded. The method is letters only, put in capitals; `CONNECT` and `TRACE` are refused. A
  header's name is a token, never digits only, which PHP keeps as an integer key, never `Accept`, `User-Agent`, a header
  of the connection or of the framing, nor a `Proxy-` header; its value is one line; the headers are held to
  `maxHeaderBytes` and `maxHeaders`, the body to `maxBytes`. Only a request of `GET`, `HEAD` or `OPTIONS` without a body
  follows redirects; the headers given never leave the scheme, host and port of the first address. No message names a
  header's value.
- `InvalidRequest`, refused before any request, and `RefusedRedirect`, a redirect answered to a request that follows
  none.
- Sending a request with headers and a body, its redirects and its credentials, in `doc/reading.md`.

### Fixed

- `SafeResponse::mediaType()`, `mediaTypeOf()` and `charset()` read by ASCII classes: under `LC_CTYPE` set to a UTF-8
  locale, PCRE took bytes outside ASCII for letters and spaces, and `text/h\xE9ml` was a media type.

## 0.2.0-alpha - 2026-11-14

### Added

- `Limits::$maxHeaderBytes`, 64 KiB by default, and `Limits::$maxHeaders`, 100 by default: the headers of an answer,
  counted as the transport reports them and once more when they are all in; past either, the transfer is aborted and
  the read throws `FetchFailed`.
- `FetchFailed::headersTooLarge()`.
- The bounds each transport of Symfony HttpClient puts on the headers by itself, in `doc/reading.md`.

### Changed

- An answer whose headers pass 64 KiB or 100 headers now fails with `FetchFailed::headersTooLarge()`, where it was
  read; raise `Limits::$maxHeaderBytes` or `Limits::$maxHeaders` to read it again.

### Fixed

- A chunk larger than the bytes that remain is cut before it joins the body: the body held never exceeds `maxBytes`,
  where it could pass it by one chunk of the transport. The body returned and the errors are unchanged.

## 0.1.0-alpha - 2026-11-12

### Added

- `SafeHttpClient`: `get()` and `head()` behind Symfony's `NoPrivateNetworkHttpClient`, whatever the transport, the
  redirects followed one by one and each checked, the silence and the whole duration bounded across the redirects,
  the body read in chunks up to its bytes or a stop mark, no proxy of the environment; `resolve`, fixed addresses still
  checked; `reset()`.
- `Limits`: the silence, the whole duration, the bytes, the redirects and the `User-Agent`, each bounded.
- `ReadRule`: the `Accept`, the media types whose body is read and the stop mark; `htmlHead()`.
- `SafeResponse`: the address that answered, the redirects, the status, the headers, the media type, the character set,
  the body and whether it is complete.
- `AddressGuard`: a first address and a redirect read by phil/url — an HTTP or HTTPS address of a host name, no IP
  address, no credentials —, a redirect resolved against the address that answered.
- `SafeHttpException`, `RefusedAddress`, `TooManyRedirects`, `FetchFailed` and `InvalidLimits`.
- The fuzz target of the guard.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
