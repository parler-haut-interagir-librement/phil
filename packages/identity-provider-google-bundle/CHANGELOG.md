# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/identity-provider-google-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.2-alpha.

### Security

- Requires `phil/identity-provider-bundle` 0.10.0-alpha, its latest security release; earlier versions are no longer
  accepted.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.

## 0.3.1-alpha - 2026-12-29

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Security

- Requires `phil/identity-provider-bundle` 0.9.1-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.3.0-alpha - 2026-12-26

### Changed

- **Break.** `GoogleSignIn::start()` returns a `GoogleRedirect`, the address and its state, and
  `GoogleProvider::start()` an `ExternalStart`, as `phil/identity-provider-bundle` 0.9 asks.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- Refuses `spomky-labs/pki-framework` before 1.6.5, which `web-token/jwt-library` installs: the earlier versions have
  advisories, the last one `GHSA-p4fv-3wh4-fgcj` of 2026-12-23, by which a chain of certificates costs seconds of CPU.
- Requires `phil/identity-provider-bundle` 0.9.0-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.4-alpha - 2026-12-22

### Security

- Requires `phil/identity-provider-bundle` 0.8.1-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.3-alpha - 2026-12-18

### Changed

- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer.
  `InvalidSecurityEventToken` implements `Phil\Ddd\Exception\DomainError`: an application catches it with the other errors of the
  domain in a single `catch`.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Requires `web-token/jwt-library` 4.3.1 or later, as `phil/identity-provider-bundle` already does: the 4.3.1 security
  release is the one the package is tested with, and the 4.2 versions are no longer accepted.
- Requires `phil/identity-provider-bundle` 0.8.0-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.2-alpha - 2026-12-16

### Changed

- Requires `phil/identity-provider-bundle` 0.7, `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on
  2026-12-15, and no earlier ones.

### Security

- Requires `symfony/http-client`, `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`,
  `symfony/security-core` and `symfony/security-http` 8.2.2: the security releases of Symfony of 2026-12-16 fix the
  advisories on the earlier versions, which are no longer accepted. The advisories fixed: `symfony/http-client`
  `CVE-2026-151740` (high), `CVE-2026-149624`, `CVE-2026-149625`, `CVE-2026-149634`, `CVE-2026-149651`,
  `CVE-2026-149652`, `CVE-2026-151737`, `CVE-2026-151741` and `CVE-2026-149626`; `symfony/http-foundation`
  `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`,
  `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high),
  `CVE-2026-149618`, `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and
  `CVE-2026-151743`; `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/security-http`
  `CVE-2026-149632` (high), `CVE-2026-149629`, `CVE-2026-151728` and `CVE-2026-151739`.
- Requires `phil/identity-provider-bundle` 0.7.1-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.2.1-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.
- Requires `phil/identity-provider-bundle` 0.6.0-alpha, released beside this version; earlier versions are no longer
  accepted.

## 0.2.0-alpha - 2026-12-08

The receiver of security events needs a lock factory, and `ReplayGuard` and
`SecurityEventReceived` change.

### Added

- `StaleSigningKeys`, the cache of Google's keys given to both of Symfony's `OidcSignatureVerifier` — the sign-in's and
  the security events' —: each set of keys read from Google is kept a second time as a last copy, served while Google
  cannot be read for at most 24 hours past the end of the freshness Google gave it by `Cache-Control`, never beyond. A
  copy served is cached for 60 seconds at most, so that Google is tried again once a minute, and the refetch for an
  unknown `kid` waits that minute too. Each time, a warning is logged and `SigningKeysServedStale` dispatched.
- The option `risc.lock_factory`, `lock.factory` by default: the lock factory under which a security event token is
  reserved.
- `SecurityEventReceived::$tokenId`, the token's stable identifier, a SHA-256 of its issuer and identifier, the same on
  every delivery, by which a listener that must act once tells deliveries apart.
- `StateNotKept`, thrown when a store did not write what a security event asked of it.
- symfony/lock and symfony/cache-contracts are required.

### Changed

- Requires `phil/safe-http` 0.3.0-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- Requires `web-token/jwt-library` 4.2.10 or later in 4.2, or 4.3.1 or later, which fix three advisories: ECDH-SS no
  longer reads an RSA private key of a key set as an elliptic curve scalar, PS256, PS384, PS512, RSA-OAEP and RSA1_5 no
  longer cost seconds without GMP, and the shared headers of a JSON JWE are no longer processed again for each
  recipient; earlier versions, and 4.3.0, are no longer accepted.
- `ReplayGuard` no longer reads then writes a token's mark apart from the work: it reserves the token's issuer and
  identifier under a lock of the Symfony Lock component before the receiver acts on it, marks it once acted on, and
  gives it back on any failure — a hold not written, a listener that throws, a mark the pool refuses —, so that two
  deliveries of a token at the same time do not both act, and a token is never acknowledged when its effects were not
  kept. `remember()` is replaced by `reserve()`, `complete()` and `release()`.
- `CacheSubjectHolds` throws `StateNotKept` when the pool does not save a hold or delete a release, instead of ignoring
  the answer of `save()` and `deleteItem()`; `RiscController` then answers `503` with `Retry-After: 60`, so that Google
  sends the token again, where it answered `202` and the hijacked account was not held.

- `RiscController` reads the token with `RequestBody::read()` of phil/safe-http: a `Content-Length` past
  `SecurityEventTokenReader::MAX_LENGTH` is read as text, so that a length too long for an integer is refused before a
  byte is read as well, and the body is read to one byte past the limit and no further.
- The `JsonException` of an answer of Google that is not a JSON object names its address by its origin alone, `/…`
  standing for its path, query and fragment. Requires `phil/url` 0.1.6-alpha; earlier versions are no longer accepted.
- `StaleDiscoveryDocument` wraps the cache pool of both of Symfony's `OidcDiscovery` — Google's discovery document and
  the configuration document of Cross-Account Protection — with the same fallback as `StaleSigningKeys`: once its day
  of freshness ends, a document Google cannot serve again — an outage, a network cut, a document `OidcDiscovery`
  refuses — is replaced by the last copy checked and saved, for at most 24 hours, cached 60 seconds at a time, its
  issuer checked again as it is read. Without it, the keys' copy was of no use once the document naming their address
  could not be read: every sign-in failed, and the endpoint of security events answered `503`. Each time, a warning is
  logged and `DiscoveryDocumentServedStale` dispatched. `StaleSigningKeys` and `StaleDiscoveryDocument` share
  `KeptCopies`, which no longer keeps a value the computation asked not to save, and caches the copy it serves even when
  the computation asked otherwise before it failed.
- Requires `phil/identity-provider-bundle` 0.5.0-alpha, which requires `web-token/jwt-library` 4.3.1 or later and reads
  the passkey answers within a size limit; earlier versions are no longer accepted.

## 0.1.0-alpha - 2026-12-01

### Added

- The configuration `phil_identity_provider_google`: the client ID and secret, the accepted Google Workspace domains,
  the profile, the prompt, the clock skew, the lifetime of a sign-in, the cache pool, the HTTP client, the clock, and
  the receiver of security events — its audiences, the age of a token, the holds and their pool.
- `GoogleProvider`, the `ExternalProvider` of phil/identity-provider-bundle for Google, and `GoogleSignIn`: the
  authorization code flow on Symfony Security's discovery, token client, signature verifier and claim checks, with a
  state, a nonce and a PKCE challenge (S256) kept in the session by `SignInAttempts` — five at most, each taken once —,
  the `iss` parameter checked, the scopes `openid` and `email` only, no refresh token and no token kept; every refusal
  `external.failed`, its cause logged without a token or the person's data.
- `GoogleClaims`: the subject, the address handed over as verified only when Google is its authority — a `gmail.com`
  address, or a Workspace account on its own domain —, the accepted domains checked on `hd`, and the name only with
  `profile`.
- `SafeHttpTransport`, `SafeHttpResponse` and `ReadChunk`: Symfony's HTTP client contract over phil/safe-http, with
  no redirect, 1 MiB and 10 seconds at most per answer, and only the options Symfony's OpenID Connect pieces use.
- The receiver of Google's Cross-Account Protection and of the Shared Signals Framework: `SecurityEventToken` and its
  events, read within bounds; `SecurityEventTokenReader`, which checks the signature against the transmitter's keys,
  its issuer, audience and age; `SecurityEventReceiver`, which closes the sessions of the linked account through the
  bundle's `Sessions`, holds a Google account disabled as hijacked until it is enabled again, acknowledges a token
  received before through `ReplayGuard`, and dispatches `SecurityEventReceived`; `TransmitterSettings`, with
  `google()`; `SubjectHolds` and `CacheSubjectHolds`.
- `RiscController` and its route `phil_identity_provider_google_risc`: `202` once acted on, `400` with the error code
  of RFC 8935, `503` when the keys cannot be read, `404` while the receiver is off; the body is read to one byte past
  16 KiB and no further, whether a `Content-Length` was sent or not.
- The Flex recipe: the bundle, its configuration and its route, and `GOOGLE_CLIENT_ID`.
- The fuzz target `google-claims`.
- The documentation in `doc/`: installation, configuration, linking accounts, Cross-Account Protection, extension
  points, testing and reference.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
