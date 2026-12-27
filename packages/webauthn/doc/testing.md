# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a network nor a browser: the authenticators of
[phil/webauthn-fixtures](https://github.com/parler-haut-interagir-librement/webauthn-fixtures), a development
requirement, hold ES256, RS256 and EdDSA keys, write them as COSE and as SPKI, and sign as an authenticator would. Each
check of `Verifier` has a test that breaks it alone. The examples of the W3C, which none of those writers made, are
verified too, or refused when they come from a frame or use an algorithm the package does not read. In the monorepo,
Infection holds the package at 100 % of covered mutants.

## Fuzz targets

| Target | Reads |
|---|---|
| `webauthn-cbor` | CBOR nobody wrote: a value, or `MalformedInput`, and a map that is a COSE key reads as one or is refused. |
| `webauthn-cose` | Public keys nobody wrote, as COSE and as SPKI: a key of one of the three algorithms, or `MalformedInput`; no key verifies an empty signature. |
| `webauthn-authenticator-data` | Authenticator data nobody wrote: its parts, all taken from the input, or `MalformedInput`. |
| `webauthn-client-data` | Client data nobody wrote: `MalformedInput` or `VerificationFailed`, never another exception. |

```sh
vendor/bin/phil-dev fuzz webauthn-cbor webauthn-cose webauthn-authenticator-data webauthn-client-data --budget=60
```

Their seeds are in `tests/Fuzz/corpus/<target>`.
