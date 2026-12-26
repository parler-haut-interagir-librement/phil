# phil/webauthn-fixtures

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/webauthn-fixtures/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/webauthn-fixtures)

**Software authenticators and CBOR writers for testing passkey code: ES256, RS256 and EdDSA keys, registrations,
sign-ins and tampered answers.**

phil/webauthn-fixtures holds what the tests of `phil/webauthn`, `phil/identity-provider-bundle` and
`phil/webauthn-step-up` need to play the authenticator's part, written once instead of copied into each: keys that
sign as a passkey would, the JSON a browser sends for each ceremony, and CBOR built value by value or byte by byte. It
is a development requirement; nothing in it belongs in production code.

## Status

| Part | State |
|---|---|
| `Authenticator`: an ES256, RS256 or EdDSA key, as COSE and SPKI, and sign-ins with any part changed or tampered with | Implemented and tested |
| `Device`: a P-256 passkey with its credential and counter, registrations with or without an attestation statement, sign-ins | Implemented and tested |
| `CborEncoder` and `CborWriter`: CBOR from PHP values, and item by item for malformed input | Implemented and tested |
| `W3cExample`: the fifteen examples of WebAuthn Level 3, written by the W3C | Implemented and tested |

## Documentation

| Document | What it covers |
|---|---|
| [Installation](doc/installation.md) | Requirements and installing. |
| [Extension points](doc/extension-points.md) | What a test may change, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require --dev phil/webauthn-fixtures
```

```php
use Phil\Webauthn\PublicKey;
use Phil\WebauthnFixtures\Device;

$device = new Device('example.com', 'https://example.com');
$registration = $device->register($challenge);       // the JSON of PublicKeyCredential.toJSON()
$signIn = $device->sign($nextChallenge, 'user-1');    // the counter moves forward
$key = PublicKey::fromCose($device->coseKey());
```

## Requirements

PHP 8.5 or later, with the `openssl` and `sodium` extensions.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).

The examples in `resources/w3c` come from the W3C, under its [Software and Document License](resources/w3c/LICENSE).
