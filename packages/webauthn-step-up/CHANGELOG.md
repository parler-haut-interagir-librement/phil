# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/webauthn-step-up` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.4.0-alpha.

### Security

- Requires `phil/webauthn` 0.2: a passkey that says it is backed up without being eligible for backup is refused, and so
  is an answer with a `topOrigin`, the sign of a cross-origin frame.
- A passkey whose backup eligibility is no longer the one of its registration is refused, unless the application says
  with null that it does not know it.

### Added

- `StoredCredential::$backupEligible`: whether the passkey was registered as eligible for backup. See
  [the passkeys](doc/installation.md#the-passkeys).

### Changed

- **Break.** `StoredCredential` takes all its arguments: `$signCount` and `$userHandle` lose their defaults, and
  `$backupEligible` has none. One left out turned its check off without a word; null says that the application does not
  know it. See [Upgrading](doc/upgrading.md#from-03-to-04).
- The development requirements take `phil/webauthn-fixtures` 0.2, the minor version released with it, and no earlier
  one.

## 0.3.0-alpha - 2026-12-26

### Added

- `Contract\StoreScope`, what keeps apart, in a store shared by every session, the challenges and confirmations of one
  sign-in from those of another; `Symfony\SessionScope` implements it with a random secret kept in the Symfony session.

### Changed

- **Break.** `Cache\CacheStore` takes a `StoreScope` after its pool: see [the cache store](doc/symfony.md#the-cache-store).
  The confirmations and challenges kept before the upgrade are asked again.

### Security

- A confirmation kept by `Cache\CacheStore` serves only the sign-in it was given in. Someone who held another session of
  the same person could use it, up to a day and even after the person had signed out, and could replace the challenge the
  person was answering.
- `Cache\CacheStore` no longer keeps the person's identifier nor the digest of the action in the pool, as its
  documentation said; the identifier of the passkey and the time stay.

## 0.2.0-alpha - 2026-12-18

### Added

- `Cache\CacheStore`, the challenges and the confirmations in a PSR-6 cache pool every server reaches, ready for
  sessions shared between servers: keys of 64 characters, digests of the person and the action, that every pool
  accepts; a challenge expires after 600 seconds and a confirmation after a day; a delete the pool reports as failed
  gives nothing back, so that a confirmation is never spent twice. Put under `Symfony\LockedStore` as soon as more
  than one process serves the site. `psr/cache` is suggested.

## 0.1.1-alpha - 2026-12-16

### Security

- Requires `symfony/http-foundation` and `symfony/security-core` 8.2.2: the security releases of Symfony of 2026-12-16
  fix the advisories on the earlier versions, which are no longer accepted. The advisories fixed:
  `symfony/http-foundation` `CVE-2026-149603` (high), `CVE-2026-149628` (high), `CVE-2026-151726` (high),
  `CVE-2026-149601`, `CVE-2026-149602`, `CVE-2026-149622`, `CVE-2026-151222` and `CVE-2026-150267`;
  `symfony/security-core` `CVE-2026-149612`, `CVE-2026-151742` and `CVE-2026-149627`.

## 0.1.0-alpha - 2026-12-11

### Added

- `StepUp`, passkey confirmation before a sensitive action for a person already signed in: `options()` gives the
  options of `navigator.credentials.get()` with user verification required and a challenge bound to the action;
  `confirm()` verifies the browser's answer and keeps a `Confirmation`; `isConfirmed()` and `spend()` tell whether
  an action holds a fresh confirmation, and use it up. Every answer that does not verify is the same `Refused`
  (`step_up.refused`), a challenge used, never issued or too old is `step_up.expired`, and a person without passkey
  gets `NoPasskey`.
- `SensitiveAction`: a name, parameters and a freshness, `0` for one confirmation for each use, which lapses after
  two minutes if never spent; its SHA-256 digest, whatever the order of the parameters, is part of the challenge.
- `RelyingParty`: the relying party identifier, the origins, HTTPS or HTTP on localhost and on the identifier or its
  subdomains, and a timeout of 30 to 600 seconds, all checked when built.
- `StoredCredential` and `Contract\CredentialSource` read the application's passkeys, each with its
  `Phil\Webauthn\PublicKey` read from a COSE key or from a SubjectPublicKeyInfo, and record each use.
- Verification by `phil/webauthn`, the library this package shares with `phil/identity-provider-bundle`: the readers
  of keys, CBOR, client data and authenticator data, and the checks of the signature and the counter, are written
  once there, without a third-party WebAuthn library.
- Verification of the answer: client data of type `webauthn.get` from an allowed origin and not from a cross-origin
  frame, the hash of the relying party identifier, the user present and verified, the passkey one of the person's,
  the user handle, the signature, and a counter that moves forward; bounds on every part of the answer.
- The sudo mode of Symfony 8.2: `Symfony\PasskeyConfirmationVoter` decides `PASSKEY_CONFIRMED` on a
  `SensitiveAction` and requests a re-authentication when it denies it; `Symfony\AuthenticationProofs` records a
  confirmation as the `hwk` or `swk`, `user` and `mfa` proofs of the token, for `IS_AUTHENTICATED_RECENTLY`;
  `swk` for a synced passkey, `hwk` otherwise, the rule `phil/identity-provider-bundle` follows too.
- `Symfony\SessionStore` and `Memory\InMemoryStore`, the challenges and confirmations kept in the session or in
  memory, the last 32 of each, under keys that are digests. `Contract\ConfirmationStore::consume()` gives back a
  confirmation and forgets it in one step, which `spend()` relies on.
- `Symfony\LockedStore`, a store shared by every server put under a symfony/lock lock for each person and action:
  of two requests that spend one confirmation at once, or answer one challenge, the second finds it gone.
  `symfony/lock` is suggested.
- The fuzz target `webauthn-step-up-assertion`.
- The package skeleton: `composer.json`, `phil-dev.php` and `composer-dependency-analyser.php`.
- The documentation in `doc/`, one file per topic, indexed by the README.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
