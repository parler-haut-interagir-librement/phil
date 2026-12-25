# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/lti` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.4-alpha.

### Changed

- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- Refuses `spomky-labs/pki-framework` before 1.6.5, which `web-token/jwt-library` installs: the earlier versions have
  advisories, the last one `GHSA-p4fv-3wh4-fgcj` of 2026-12-23, by which a chain of certificates costs seconds of CPU.

## 0.3.3-alpha - 2026-12-22

### Fixed

- Tokens, login states, nonces and the skew allowed to a score last the time set around a change of time, when the clock
  runs in a timezone that has one: it was an hour off.

### Security

- The access token of a platform goes only to the origins of the addresses the launch gave for the service and to that
  of the token endpoint: `AgsClient` and `NrpsClient` followed the `next` of a `Link` header, or the address of a line
  item, to any other host with the token. Such an address is now refused with an `InvalidRequest`, before a token is
  asked for; `NrpsClient::members()` stops there.

## 0.3.2-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.1.6 and 0.2.

## 0.3.1-alpha - 2026-12-16

### Security

- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.3.0-alpha - 2026-12-15

### Security

- A launch is bound to the browser that started its login (audit P-11): `LoginInitiator` makes a browser binding of 32
  random bytes beside the `state` and the `nonce`, kept in `LoginState::$browserBinding`, that the application gives
  the browser apart from the address, a cookie for instance. `LaunchValidator::validate()` takes it as a third argument
  and refuses, before reading the token, a launch whose browser holds no binding or another: a launch started by an
  attacker in their own browser and posted from someone else's signs no one in.
- `AgsService` refuses a score dated more than `$maxClockSkew` seconds after the platform's clock, 300 by default
  (`DEFAULT_MAX_CLOCK_SKEW`), with an `InvalidData` (audit P-53): kept, such a score made every correction of the
  learner's score older than it, until that moment.
- Requires `phil/safe-http` 0.5.0-alpha, released beside this version with its security fixes (credentials kept on the
  first origin across redirects, host lookup bounded by the timeout); earlier versions are no longer accepted.

### Changed

- `LoginState` takes the browser binding as its last argument, `LoginStates::take()` takes it after the state and
  finds only the state saved with it, and `LaunchValidator::validate()` requires it.
- `AgsService` takes a PSR-20 clock, after the score store, and the seconds of `$maxClockSkew`.
- Accepts `phil/url` 0.2, the minor version its main branch opens, as well as 0.1.6.

## 0.2.4-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.2.3-alpha - 2026-12-08

### Changed

- Requires `phil/safe-http` 0.3.0-alpha, released beside this version; earlier versions are no longer accepted.

### Security

- Requires `web-token/jwt-library` 4.3.1 or later, which fixes three advisories: ECDH-SS no longer reads an RSA private
  key of a key set as an elliptic curve scalar, PS256, PS384, PS512, RSA-OAEP and RSA1_5 no longer cost seconds without
  GMP, and the shared headers of a JSON JWE are no longer processed again for each recipient; earlier versions, 4.2
  included, are no longer accepted. `JwtSigner` no longer calls `JWSBuilder::create()`, deprecated in 4.3.0.
  `RsaPrivateKey` and `RsaPublicKey` build and read their keys through an instance of `JWKFactory`, no longer its
  static methods, deprecated in 4.3.0.
- The messages of `ServiceFailed` from `SafeHttpServiceClient`, `SafeHttpKeySetSource` and `ServiceCall` show the
  address of a service or a key set of the platform by its origin alone, `/…` standing for its path, query and
  fragment, where a platform may keep a tenant, a context or a token. Requires `phil/url` 0.1.6-alpha; earlier
  versions are no longer accepted.

## 0.2.2-alpha - 2026-12-01

### Security

- Requires `web-token/jwt-library` 4.2.6 or later, which fixes the advisories published on 2026-10-30 and 2026-11-08:
  the length of an AES-GCM tag, the key sizes of `dir`, AES key wrap and RSA, the timing of RSA-OAEP and RSA1_5, the
  cost of a crafted token, and decryption keys in stack traces; earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.

## 0.2.1-alpha - 2026-11-24

### Changed

- Requires the latest minor of each dependency (`symfony/cache-contracts` 3.8, `symfony/service-contracts` 3.8).

## 0.2.0-alpha - 2026-11-17

`ScoreStore::record()` answers whether it kept the score, `AgsService::lineItems()`
answers a page, and `DeepLinkingResult` gains its key and its claims.

### Added

- `DeepLinkingResult::$key`, the name of a deep linking response for good — a SHA-256 of its client and of its nonce —,
  `DeepLinkingResult::key()`, which gives it, `DeepLinkingResult::$claims`, the verified claims of the response, and
  `DeepLinkingResult::fromClaims()`, which reads them again without the token, so that an application that kept them
  handles a response again after a failure.

### Changed

- `ScoreStore::record()` compares the moment of the score with the one kept and writes in one atomic step, and answers
  whether it kept the score; `AgsService::score()` answers its result instead of reading the latest score first, so
  that of two scores of one learner written at once the more recent stays. `InMemoryScoreStore` keeps the more recent
  score; a store of the application's own implements the new contract.
- `AgsService::lineItems()` answers a page — `lineItems`, `limit` and `nextOffset` — as `NrpsService::page()` does:
  the store is asked for one line item more than the limit, 100 by default and 1,000 at most, so that the next page is
  known at every size, also without a limit and beyond 1,000.
- `DeepLinkingReturn::read()` builds its result by `DeepLinkingResult::fromClaims()`; the constructor of
  `DeepLinkingResult` takes the key first and the claims last.

## 0.1.0-alpha - 2026-11-15

### Added

- `Jwt`, `JwtSigner` and `JwtVerifier`: compact tokens read with bounded size and depth before any other reader sees
  them, critical header parameters and unencoded payloads refused; signed and verified through `web-token/jwt-library`
  with `RS256` and the key identifier, by `RS256` only with the key their `kid` names, the key set read again once when
  it lacks it; `exp`, `iat` and `nbf` checked by a PSR-20 clock with a leeway and a longest age.
- `RsaPublicKey`, `RsaPrivateKey`, `KeySet`, the port `KeyStore` and `InMemoryKeyStore`: JSON Web Keys of
  `web-token/jwt-library`, RSA of 2048 to 8192 bits with an odd exponent of at least 3, read from PEM, encrypted or not,
  or from JSON Web Keys, written to key sets and to a private JSON Web Key or its JSON for a store that seals them, read back by `fromJson()`,
  named by their RFC 7638 thumbprint when they have no identifier, generated for a rotation; retired public keys
  published beside the current one. A dump of a private key shows its identifier and its public half only.
- The port `KeySetSource`, `SafeHttpKeySetSource` over `phil/safe-http` and `CachedKeySetSource` over Symfony's cache
  contracts, whose refresh is bounded to once a minute per address.
- The messages of LTI 1.3: `LaunchMessage` read from claims and written back, with `MessageType`, `Roles` and the
  vocabularies `ContextRole`, `InstitutionRole` and `SystemRole`, `Person`, `Context`, `ResourceLink`, `ToolPlatform`,
  `LaunchPresentation`, the custom claims, `AgsEndpoint`, `NrpsEndpoint` and `DeepLinkingSettings`; `Launch` with its
  issuer, client and every claim; `Claim`, the names of the claims.
- The tool: `LoginRequest` and `LoginInitiator`, which answers a third-party initiated login with an authentication
  request, a `state` and a `nonce` remembered for the launch, and a target on the tool's origin; `LaunchValidator`,
  which verifies the launch; `DeepLinkingResponder`, which signs the content items picked.
- The platform: `LaunchStarter`, `AuthenticationRequest` and `LaunchIssuer`, which start a launch and sign its
  `id_token` for the person signed in; `DeepLinkingReturn` and `DeepLinkingResult`; the token endpoint
  `TokenEndpoint`, `AccessToken`, `IssuedToken`, the port `AccessTokens` and `ServiceGuard`; `AgsService` with the ports
  `LineItemStore` and `ScoreStore`; `NrpsService` with the port `Roster`.
- Deep Linking 2.0: `ResourceLinkItem`, `LinkItem`, `FileItem`, `HtmlItem` and `ImageItem`, with `Image` and
  `LineItemRequest`, read by `ContentItems`.
- LTI Advantage for the tool: `AccessTokenProvider` (client credentials by JWT assertion, RFC 7523, cached), `AgsClient`
  with `LineItem`, `Score`, `Result`, `ActivityProgress` and `GradingProgress`, `NrpsClient` with `Member`,
  `MemberStatus` and `MembershipPage`; `Scope`, the scopes.
- The port `ServiceClient` and `SafeHttpServiceClient`, which sends every authenticated call — the token endpoint,
  Assignment and Grade Services, Names and Role Provisioning Services — through `SafeHttpClient::send()` of
  `phil/safe-http`: HTTPS only, private networks refused, no redirect by default, the headers kept on the origin of the
  address, the answer bounded to 4 MiB by default; `LinkHeader`, which reads the `Link` header of RFC 8288.
- The ports `PlatformRegistrations`, `ToolRegistrations`, `LoginStates` and `Nonces`, and adapters in memory of every
  port.
- Fuzz targets for the tokens and key sets, the claims of a launch and the content items, and the `Link` header.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`.
