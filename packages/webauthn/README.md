# phil/webauthn

[![OpenSSF Scorecard](https://api.scorecard.dev/projects/github.com/parler-haut-interagir-librement/webauthn/badge)](https://scorecard.dev/viewer/?uri=github.com/parler-haut-interagir-librement/webauthn)

**Verify passkeys once, for every PHIL package: keys, CBOR, client and authenticator data, signatures and counters.**

phil/webauthn holds the verification of WebAuthn responses that `phil/identity-provider-bundle` and
`phil/webauthn-step-up` share, so that the code which decides whether a passkey proved anything exists once. It reads
what a browser and an authenticator send, with a bound on every part, and checks it as WebAuthn Level 3 asks, without
a third-party WebAuthn framework: P-256 keys with ES256, RSA keys of at least 2048 bits with RS256 and Ed25519 keys with
EdDSA, read from a COSE key or from a SubjectPublicKeyInfo.

It is a library for packages that run the ceremonies themselves: options, challenges, the lookup of a passkey by its
identifier and attestation statements stay theirs. A site that wants sign-in uses `phil/identity-provider-bundle`; a
site that wants to ask a passkey again before a sensitive action uses `phil/webauthn-step-up`.

## Status

| Part | State |
|---|---|
| `Verifier`: client data, relying party, user present and verified, backup flags, signature and counter, for both ceremonies | Implemented and tested |
| `PublicKey`: ES256, RS256 and EdDSA keys read from COSE or SPKI, signatures verified | Implemented and tested |
| `VerifiedAssertion`: what a sign-in proved, and its RFC 8176 method, `hwk` or `swk` | Implemented and tested |
| `Cbor`, `AuthenticatorData`, `ClientData`, `Base64Url`: bounded readers | Implemented and tested |
| Fuzz targets for CBOR, keys, client data and authenticator data | Implemented |
| Attestation statements, options and challenges | Left to the packages that use it |

## Documentation

| Document | What it covers |
|---|---|
| [Security](doc/security.md) | What is verified, in which order, the bounds, and the limits. |
| [Extension points](doc/extension-points.md) | What a package may replace or add, and when it is stable. |
| [Testing](doc/testing.md) | The package's tests and fuzz targets. |
| [Reference](doc/reference.md) | Every public type, with its role. |

## Quick start

```sh
composer require phil/webauthn
```

```php
use Phil\Webauthn\Exception\WebauthnException;
use Phil\Webauthn\PublicKey;
use Phil\Webauthn\Verifier;

$verifier = new Verifier('example.com', ['https://example.com']);

try {
    $assertion = $verifier->verifyAssertion(
        $clientDataJson,           // the bytes the browser sent, base64url-decoded
        $authenticatorData,
        $signature,
        $challenge,                // the challenge issued, as base64url
        PublicKey::fromCose($passkey->coseKey),
        $passkey->signCount,
        $passkey->backupEligible,  // the flag BE of the registration, null when it was not kept
    );
} catch (WebauthnException) {
    // Refuse, with one message whatever failed.
}

$passkey->recordUse($assertion->signCount);
$methods = [$assertion->keyMethod(), 'user'];
```

## Requirements

PHP 8.5 or later with `ext-mbstring`, `ext-openssl` and `ext-sodium`; no other package.

## Contributing

Contributions are welcome on the PHIL monorepo: read the [contribution guide](CONTRIBUTING.md) and the
[code of conduct](CODE_OF_CONDUCT.md). Report a vulnerability privately, as the [security policy](SECURITY.md)
explains, never in a public issue.

## License

MIT, © Philippe Gamache, doing business as Le Gnome Archiviste; a Parler Haut Interagir Librement project. See [LICENSE](LICENSE).
