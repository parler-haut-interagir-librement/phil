# Changelog

[Français](CHANGELOG.fr.md)

All notable changes to `phil/webauthn-fixtures` will be documented in this file.

Updates should follow the [Keep a CHANGELOG](https://keepachangelog.com/) principles. Until the package is launched
publicly, split to its public repository, this file keeps one "Added" section that describes the current state.

## NEXT - YYYY-MM-DD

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
