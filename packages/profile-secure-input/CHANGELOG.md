# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/profile-secure-input` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.9-alpha.

### Changed

- Accepts `phil/rate-limit-bundle` 0.4, the minor version its main branch opens, as well as 0.3.3.
- Accepts `phil/safe-http` 0.6, the minor version its main branch opens, as well as 0.5.1.

### Security

- Requires `phil/upload-scan-bundle` 0.2.4-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.8-alpha - 2026-12-22

### Security

- Requires `phil/rate-limit-bundle` 0.3.3-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/upload-scan-bundle` 0.2.3-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/url-bundle` 0.4.0-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/spam-protection-bundle` 0.4.3-alpha, its latest security release; earlier versions are no longer
  accepted.

## 0.1.7-alpha - 2026-12-18

### Changed

- Accepts `phil/url-bundle` 0.3, the minor version its main branch opens, as well as 0.2.1.

### Security

- Requires `phil/rate-limit-bundle` 0.3.2-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/upload-scan-bundle` 0.2.2-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.6-alpha - 2026-12-16

### Changed

- Requires `phil/safe-http` 0.5 and `phil/upload-scan-bundle` 0.2, the minor versions published on 2026-12-15, and no
  earlier ones.

### Security

- Requires `phil/rate-limit-bundle` 0.3.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/safe-http` 0.5.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/spam-protection-bundle` 0.4.2-alpha, its latest security release; earlier versions are no longer
  accepted.
- Requires `phil/upload-scan-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.
- Requires `phil/url-bundle` 0.2.1-alpha, its latest security release; earlier versions are no longer accepted.

## 0.1.5-alpha - 2026-12-11

### Changed

- Requires `phil/safe-http` 0.3.0-alpha, released beside this version; earlier versions are no longer accepted.
- Accepts `phil/rate-limit-bundle` 0.3, the minor version its main branch opens, as well as 0.2.
- Accepts `phil/safe-http` 0.4, the minor version its main branch opens, as well as 0.3.
- Accepts `phil/spam-protection-bundle` 0.4, released beside this version, as well as 0.3.

## 0.1.4-alpha - 2026-12-01

### Changed

- It follows `phil/url-bundle` 0.2, the minor version published on 2026-12-01, instead of 0.1.

### Security

- Requires `phil/safe-http` 0.2.5-alpha, which refuses a redirect from HTTPS to HTTP and keeps the secrets of an address
  out of its error messages, and no longer accepts the vulnerable versions of its own dependencies; earlier versions are
  no longer accepted.
- Requires `phil/spam-protection-bundle` 0.3.2-alpha, which keeps the nonce of a token out of its lock and cache keys
  and derives the key of the counts per client by HKDF, and no longer accepts the vulnerable versions of its own
  dependencies; earlier versions are no longer accepted.
- Requires `phil/upload-scan-bundle` 0.1.3-alpha, which compares the quarantine with `public/` once their links are
  followed and conflicts with an EasyAdmin open to GHSA-f7rw-7wx5-3c54; earlier versions are no longer accepted.

## 0.1.3-alpha - 2026-11-29

### Changed

- It follows `phil/rate-limit-bundle` 0.2, whose controllers carry Symfony's own `#[RateLimit]`.

## 0.1.2-alpha - 2026-11-24

### Fixed

- It follows `phil/spam-protection-bundle` 0.3, the minor published on 2026-11-20, instead of 0.2, beside which it did
  not install. In production, the tokens already used need a Doctrine connection or a lock factory every server
  shares.

## 0.1.1-alpha - 2026-11-20

An application installs the profile without `doctrine/dbal` and without sessions. A
patch version and not a minor one: the members keep their minor versions, only their floors move.

### Changed

- It requires `phil/url-bundle` 0.1.3 or later, which boots without `doctrine/dbal`, and `phil/upload-scan-bundle`
  0.1.1 or later, whose quarantine page checks its token by the origin of the request, without a session.
- The documentation no longer asks the application for `doctrine/dbal`, nor for CSRF protection with sessions.

## 0.1.0-alpha - 2026-11-18

### Added

- The metapackage `phil/profile-secure-input`, which installs the PHIL packages that guard what users send a Symfony
  application: `phil/url-bundle` `^0.1`, `phil/safe-http` `^0.2`, `phil/rate-limit-bundle` `^0.1`,
  `phil/spam-protection-bundle` `^0.2` and `phil/upload-scan-bundle` `^0.1`.
- The documentation: what each member does and why it belongs to the profile, the files each member brings, the
  stability a PHIL alpha needs, registering the bundles without Flex, how the constraints move, and how to leave out
  one member by requiring the others directly.
- A functional test that boots a Symfony kernel with the bundles of every member registered.
