# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/saml-sp-bundle` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.3.0-alpha.

### Added

- `public_origin`: the address of the site, such as `https://example.com`, that the addresses of the service provider
  are on. A recipe for 0.3 reads it from `APP_PUBLIC_ORIGIN`.
- `SamlAttributes::SESSION_END`, the attribute of the token that holds when the session ends at the identity provider,
  and `SamlSessionExpired`, the reason of a session ended then.

### Changed

- **Breaking**: in the `prod` environment, an application with an identity provider and neither `public_origin` nor
  `framework.trusted_hosts` no longer boots, a fixed `entity_id` or not. Set one of them before updating.
- **Breaking**: `SamlLoginSucceeded` is announced once Symfony accepted the sign-in, no longer by `SamlUsers::user()`.
  A listener that refused a sign-in with an exception moves to a `UserChecker`.
- A session ends when the one of the identity provider does, at the `SessionNotOnOrAfter` of the assertion plus
  `clock_skew`, when the identity provider sends one.
- `SamlLogoutReceived` is announced after the session of the browser ended, no longer before.
- Without a signing key, the metadata no longer publishes the logout service, which could not answer: ask each
  identity provider to import it again.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- The audience and the recipient expected of an assertion no longer follow an unchecked `Host` header. With an identity
  provider that signs for several services with one key, the operator of another of them could sign in as somebody else,
  with the assertion made for their own service.
- A logout request of the identity provider ends the session of the browser as soon as it is verified. Without a
  signing key, without a logout service in the metadata of the identity provider, or when a listener of
  `SamlLogoutReceived` failed, the session stayed open, and the request sent again was refused as a replay.
- A response that answers a pending logout request is refused at the sign-in, and with `bind_to_browser` a request
  bound to no browser too: a member of the organisation could sign another person in to their own account.
- `SamlLoginSucceeded` is no longer announced for a person whom the `UserChecker` refuses, such as a suspended account.
- Requires `phil/saml-sp` 0.3, its latest security release; earlier versions are no longer accepted. The reason of
  `SamlResponseRefused` no longer repeats a status a stranger wrote, and `phil:saml:check` keeps the cached metadata
  when the new one cannot be fetched.

## 0.2.0-alpha - 2026-12-22

### Added

- `shared_pool`, off by default: declares that every server shares the store of `cache_pool`, when its definition does
  not tell.
- `PoolLocality::isShared()`: whether a pool is on the Redis, Valkey, Memcached, PDO, Doctrine DBAL, MongoDB or
  Couchbase adapter of Symfony.

### Changed

- Requires `phil/saml-sp` 0.2, whose `LogoutProcessor` takes the replay guard; earlier versions are no longer accepted.

### Security

- In the `prod` environment, without a database, the container fails to build when nothing tells that every server
  shares `cache_pool` — a class of the application, `TagAwareAdapter`, a chain of pools —, unless `shared_pool` or
  `single_server` is set: such a pool was taken as shared, `cache.app.taggable` on the filesystem included.
- A logout request sent again is refused with 400, neither announced nor answered: its ID is remembered with the
  accepted assertions, in the same table or cache pool.

## 0.1.5-alpha - 2026-12-18

### Changed

- Accepts `phil/url` 0.3, the minor version its main branch opens, as well as 0.2.

### Security

- Refuses `symfony/cache` before 8.2.2 when installed: the package runs it when the application has it, and the security
  releases of Symfony of 2026-12-16 fix the advisories on the earlier versions, which are no longer accepted. The
  advisories fixed: `symfony/cache` `CVE-2026-149635` (high) and `CVE-2026-149637` (high).

## 0.1.4-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/url` 0.2, the minor versions published on 2026-12-15, and no earlier ones.

### Security

- Requires `symfony/http-foundation`, `symfony/http-kernel`, `symfony/routing`, `symfony/security-core` and
  `symfony/security-http` 8.2.2: the security releases of Symfony of 2026-12-16 fix the advisories on the earlier
  versions, which are no longer accepted. The advisories fixed: `symfony/http-foundation` `CVE-2026-149603` (high),
  `CVE-2026-149628` (high), `CVE-2026-151726` (high), `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`,
  `CVE-2026-151222` and `CVE-2026-150267`; `symfony/http-kernel` `CVE-2026-149617` (high), `CVE-2026-149618`,
  `CVE-2026-149623`, `CVE-2026-149630`, `CVE-2026-149636`, `CVE-2026-149646`, `CVE-2026-150097` and `CVE-2026-151743`;
  `symfony/routing` `CVE-2026-149619`, `CVE-2026-149620` and `CVE-2026-149621`; `symfony/security-core`
  `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`; `symfony/security-http` `CVE-2026-149632` (high),
  `CVE-2026-149629`, `CVE-2026-151728` and `CVE-2026-151739`.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/saml-sp` 0.1.4-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-12-11

### Changed

- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.

## 0.1.2-alpha - 2026-12-08

### Security

- Requires `phil/saml-sp` 0.1.2-alpha, whose messages show a metadata address by its origin alone; earlier versions are
  no longer accepted.

### Changed

- Requires `phil/safe-http` 0.3.0-alpha and `phil/url` 0.1.6-alpha, released beside this version; earlier versions are
  no longer accepted.
- The cookie that binds a sign-in to its browser expires at the time of the bundle's clock (`clock`), no longer of the
  system's: `SamlController` takes the clock last, optional, Symfony's `Clock::get()` without one. `symfony/clock` is
  required.

## 0.1.1-alpha - 2026-12-01

### Security

- Requires `phil/saml-sp` 0.1.1-alpha, which no longer accepts the vulnerable versions of its own dependencies; earlier
  versions are no longer accepted.
- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.

## 0.1.0-alpha - 2026-11-24

### Added

- The configuration `phil_saml_sp`: the service provider — entity ID, signing and encryption key pairs in PEM, name
  identifier format, signed requests —, the security options — clock skew, age of a response, SHA-1, smallest RSA key,
  localhost, browser binding, cookie —, the targets, the cache pool, the store of the accepted assertions, the clock,
  the HTTP client, and the identity providers by key, each with its metadata from an address, a file or XML, the
  certificates it must be signed with, a preset of claim names (Microsoft Entra ID, Okta, LDAP), its attribute names,
  group roles, default roles, and what its responses must be.
- `IdentityProviders`: the identity providers, their metadata through the cache of phil/saml-sp, the service provider
  each one sees, its routes as entity ID by default; forgotten between the requests of a worker.
- The routes of each identity provider: the metadata of the service provider, the login with a local target, the
  assertion consumer service and the logout service.
- `SamlLogin` and `SamlAuthenticator`: a sign-in remembered under its ID, which travels as the relay state, bound by
  a `Secure`, `HttpOnly`, `SameSite=None` cookie to the browser that started it, completed by the checks of
  phil/saml-sp, the person sent back to a local path only; a refusal answers 403 with no detail.
- `SamlAccounts`, `SamlUsers`, `SamlUser` and `SamlUserProvider`: the account of the application found or created at
  the first sign-in, or a user of the session with the roles its groups give; no SCIM.
- `SamlLogout`, `SingleLogoutListener` and the logout service: Symfony's logout carried on to the identity provider,
  its response checked against the request, and the logout of the identity provider ending the session of the browser
  and answered, every message signed.
- The events `SamlLoginSucceeded`, `SamlAccountCreated`, `SamlLogoutReceived` and `SamlResponseRefused`.
- The accepted assertions in the table of `DbalReplayGuard` on the Doctrine DBAL connection when the application has
  one, `CacheReplayGuard` on the cache pool otherwise, by `replay_guard` (store, connection, table);
  `phil:saml:purge-assertions`, which deletes the expired rows, for a scheduled task.
- In the `prod` environment, a cache pool local to each server — APCu, array, filesystem, system, `cache.app` by
  default — refused as the store of the accepted assertions when the container is built, with what to do, unless
  `single_server` says the application runs on one server.
- `phil:saml:check`: the metadata of each identity provider fetched again, and the expiry of every certificate.
- The page of the HTTP-POST binding, without inline script, and its Stimulus controller; the Flex recipe and its test.
- Unit tests and a test application that signs in, refuses a replay and another browser, and signs out both ways.
- The documentation in `doc/`, with guides for Microsoft Entra ID and Okta, indexed by the README; `CONTRIBUTING.md`,
  `SECURITY.md` and `CODE_OF_CONDUCT.md`.
