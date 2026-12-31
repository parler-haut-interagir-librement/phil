# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/wallet-passes` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.1.0-alpha.

### Added

- `ApplePass` and `PassPackager`: event tickets, coupons, store cards and generic passes for Apple Wallet, in several
  languages, as a signed `.pkpass` file. The QR code is always there, and first by default.
- `SigningIdentity`: the certificate, its key and the WWDR intermediate, from PEM or a `.p12` file, verified together.
- `UpdateService`, `PassRegistry` and `AuthenticationTokens`: the web service Apple Wallet calls, without routes or
  tables, with tokens that survive a change of secret. `InMemoryPassRegistry` for tests, `PassRegistryContract` for
  yours.
- `PushSender` and `UpdateNotifier`: tell the phones that a pass changed; the devices Apple no longer knows are
  forgotten.
- `WalletApi`: event tickets and generic passes for Google Wallet, created, replaced, cancelled. The name of the holder
  is absent unless given.
- `SaveLinks`: the signed link of the Google button, with identifiers only.
- The documentation in `doc/`, with its French mirror: the services, the routes and a registry for MySQL and PostgreSQL
  are ready to copy into a Symfony application, and are the ones the tests run.
