# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/webauthn-fixtures` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles.

## Unreleased

The next version is 0.2.0-alpha.

### Added

- `W3cExample`: the fifteen examples of the "Test Vectors" of WebAuthn Level 3, a registration and a sign-in each, and
  the certificate their attestations chain to. They cover ES256, ES384, ES512, RS256, Ed25519 and Ed448, a cross-origin
  frame, a `topOrigin`, a credential identifier of 1023 bytes and the attestation formats. The data is under the W3C
  Software and Document License, in `resources/w3c`.

### Changed

- The development requirements take `phil/webauthn` 0.2, the minor version released with it, and no earlier one.

## 0.1.0-alpha - 2026-12-11

### Added

- `Authenticator`: an ES256, RS256 or EdDSA key, made once per algorithm and process or its own (`shared: false`),
  written as COSE and as SPKI, and sign-ins as `PublicKeyCredential.toJSON()` writes them, with every part an argument
  and a callable to tamper with the answer; base64url and PEM-to-DER helpers.
- `Device`: a P-256 passkey with its credential identifier and counter, registrations with or without an attestation
  statement, sign-ins in JSON or as raw parts, and a counter that moves forward or stays at zero.
- `CborEncoder`, which writes PHP values as CBOR, and `CborWriter`, which writes items one by one for malformed input.
- Tests against the examples of RFC 8949 and against `phil/webauthn`, which verifies every answer.
- The documentation in `doc/`, one file per topic, indexed by the README, and its French mirror.
- `CONTRIBUTING.md`, `SECURITY.md` and `CODE_OF_CONDUCT.md`, each with its French twin beside it.
