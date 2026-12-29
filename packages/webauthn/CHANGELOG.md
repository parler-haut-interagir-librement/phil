# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/webauthn` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Changed

- The development requirements take `phil/webauthn-fixtures` 0.2, the minor version released with it, and no earlier
  one.

### Security

- `Verifier` refuses a passkey that says it is backed up without being eligible for backup, at registration and at
  sign-in, as WebAuthn Level 3 asks. It was accepted, and its `keyMethod()` was `swk`.
- `Verifier::verifyAssertion()` refuses a passkey whose backup eligibility is no longer the one of its registration,
  when the caller gives it: the standard says that it never changes.
- Client data with a `topOrigin`, whatever its value, counts as coming from a cross-origin frame and is refused, even
  when `crossOrigin` is absent or false.

### Added

- `Verifier::verifyAssertion()` takes, last and optional, whether the passkey was registered as eligible for backup.

## 0.1.0-alpha - 2026-12-11

### Added

- `Verifier`, the checks of WebAuthn Level 3 that `phil/identity-provider-bundle` and `phil/webauthn-step-up` shared,
  written once: `verifyRegistration()` gives the authenticator data of a registration whose client data of type
  `webauthn.create` answers the challenge from an allowed origin, for the relying party identifier, with the user
  present and verified when required, and whose credential key reads; `verifyAssertion()` checks the same of a
  `webauthn.get`, then the signature over the authenticator data and the hash of the client data, and a counter that
  moves forward when the authenticator keeps one. User verification is required unless the caller says otherwise.
- `VerifiedAssertion`: the counter, user verification, backup eligibility and backup state of a sign-in, and
  `keyMethod()`, its RFC 8176 method: `swk` for a passkey backed up, `hwk` otherwise.
- `PublicKey`: P-256 keys with ES256, RSA keys of at least 2048 bits with RS256 and Ed25519 keys with EdDSA, read from
  a COSE key or from a SubjectPublicKeyInfo of at most 2048 bytes; ECDSA signatures in DER, as WebAuthn writes them.
  `Algorithm` names the three by their COSE identifiers.
- `Cbor`: definite lengths, eight levels and 1024 items at most, no tag, no float, keys that are integers or texts
  distinct once PHP reads them, `undefined` read as null, no length trusted beyond the bytes left.
- `AuthenticatorData` of 37 to 4096 bytes, with the attested credential data and the extensions; `ClientData` of at most
  4096 bytes and four levels, where a `crossOrigin` other than `false` counts as a cross-origin frame; `Base64Url`
  read strictly, one spelling for each value.
- `Exception\MalformedInput` and `Exception\VerificationFailed`, both `Exception\WebauthnException`.
- The fuzz targets `webauthn-cbor`, `webauthn-cose`, `webauthn-authenticator-data` and `webauthn-client-data`.
