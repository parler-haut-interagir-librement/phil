# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/identity-provider-apple-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.2-alpha.

### Security

- Requires `phil/identity-provider-bundle` 0.10.0-alpha, its latest security release; earlier versions are no longer
  accepted.

### Changed

- Accepts `phil/ddd-bundle` 0.7, the minor version its main branch opens, as well as 0.5 and 0.6.

## 0.2.1-alpha - 2026-12-29

### Changed

- Accepts `phil/ddd-bundle` 0.6, the minor version its main branch opens, as well as 0.5.

### Security

- Requires `phil/identity-provider-bundle` 0.9.1-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.2.0-alpha - 2026-12-26

### Changed

- **Break.** `AppleRedirect` carries the state of the sign-in, and `AppleProvider::start()` returns an
  `ExternalStart`, as `phil/identity-provider-bundle` 0.9 asks.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- Refuses `spomky-labs/pki-framework` before 1.6.5, which `web-token/jwt-library` installs: the earlier versions have
  advisories, the last one `GHSA-p4fv-3wh4-fgcj` of 2026-12-23, by which a chain of certificates costs seconds of CPU.
- Requires `phil/identity-provider-bundle` 0.9.0-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.4-alpha - 2026-12-22

### Security

- Requires `phil/identity-provider-bundle` 0.8.1-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.3-alpha - 2026-12-18

### Changed

- Requires `phil/ddd-bundle` 0.5 and `phil/ddd` 0.1, the shared vocabulary of the bundles with a Domain layer.
  `InvalidNotification` implements `Phil\Ddd\Exception\DomainError`: an application catches it with the other errors of the
  domain in a single `catch`.
- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Requires `web-token/jwt-library` 4.3.1 or later, as `phil/identity-provider-bundle` already does: the 4.3.1 security
  release is the one the package is tested with, and the 4.2 versions are no longer accepted.
- Requires `phil/identity-provider-bundle` 0.8.0-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.2-alpha - 2026-12-16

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

## 0.1.1-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.
- Requires `phil/identity-provider-bundle` 0.6.0-alpha, released beside this version; earlier versions are no longer
  accepted.

## 0.1.0-alpha - 2026-12-08

### Added

- Sign in with Apple as a federated provider of phil/identity-provider-bundle's module `external`: `AppleProvider` and
  `AppleSignIn`, the authorization code flow on Symfony's `OidcDiscovery`, `OidcClient` and `OidcIdToken`, with a state
  and a nonce of 256 bits, the answer by `POST` (`form_post`), and no token kept.
- The attempt kept in a cache pool under the SHA-256 of its state, bound to the browser by the cookie
  `__Host-phil_idp_apple` (`Secure`, `HttpOnly`, `SameSite=None`) whose SHA-256 it keeps, and taken once.
- `ClientSecret`: the client secret, a JWT the team signs ES256 at each request, valid five minutes, sent
  `client_secret_post`; `TeamKeyInterface`, `PemTeamKey`, which reads the `.p8` from Symfony secrets at each signature,
  and `Es256Signature`, which turns a DER signature into JWS's R and S. A `team_key` holding `PRIVATE KEY` is refused
  when the container compiles; `team_key_service` names a key kept in a KMS or an HSM.
- `AppleKeys` and `AppleTokenVerifier`: Apple's keys read from `https://appleid.apple.com/auth/keys`, kept an hour in a
  PSR-6 pool, read again at most once a minute for an unknown key, served up to a day while Apple cannot be read, with
  a warning in the log, then refused, the read tried again a minute later; tokens checked `RS256` only, a `kid`
  required, 16 KiB and 16 levels of JSON at most.
- `AppleClaims`: the address read from the ID token only, verified when `email_verified` and Apple is its authority —
  the private relay, `icloud.com`, `me.com`, `mac.com` —; the name of the first answer's `user` field, read once the
  token is checked, 4 KiB at most, cleaned and cut to 200 characters.
- The receiver of Apple's server-to-server notifications: `NotificationReader`, `NotificationReceiver`, `ReplayGuard`,
  `LinkedSessions` and `NotificationController` (`200`, `400`, `503`, `404` while off); `consent-revoked` closes the
  sessions of the linked account, the link removed on option, `account-deleted` — or `account-delete`, as Apple's
  documentation spelled it until it was corrected — closes them and removes the link unless configured otherwise,
  `email-disabled` and `email-enabled` are dispatched only; `AppleNotificationReceived` carries identifiers only.
  `notifications.audiences`, the primary App ID the endpoint is registered on, is required when the receiver is on;
  `event_time` is read as seconds, or as milliseconds past the year 5138, Apple having sent both. The body is read by
  phil/safe-http's `RequestBody::read()`: a `Content-Length` past 20 KiB is refused before a byte is read, and the
  stream is read to one byte past 20 KiB and no further.
- `SafeHttpTransport`, `SafeHttpResponse` and `ReadChunk`: Symfony's HTTP client contract over phil/safe-http.
- The configuration `phil_identity_provider_apple`, the route of the notifications, the Flex recipe, the fuzz target
  `apple-claims` and the documentation in `doc/`.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.

### Security

- Requires `web-token/jwt-library` 4.2.10 or later in 4.2, or 4.3.1 or later, which fix three advisories: ECDH-SS no
  longer reads an RSA private key of a key set as an elliptic curve scalar, PS256, PS384, PS512, RSA-OAEP and RSA1_5 no
  longer cost seconds without GMP, and the shared headers of a JSON JWE are no longer processed again for each
  recipient; earlier versions, and 4.3.0, are no longer accepted.
