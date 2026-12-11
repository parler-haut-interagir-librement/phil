# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a network nor a browser: the authenticator of
[phil/webauthn-fixtures](https://github.com/parler-haut-interagir-librement/webauthn-fixtures), a development
requirement, holds an ES256, an RS256 and an EdDSA key, writes them as COSE and as SPKI, and signs assertions as a
browser and an authenticator would. Each check of `confirm()` has a test that breaks it alone. In the monorepo,
Infection holds the package at 100 % of covered mutants.

## Fuzz targets

| Target | Reads |
|---|---|
| `webauthn-step-up-assertion` | Browser answers nobody wrote: an answer whose client data and authenticator data read, or `MalformedInput`, never another exception nor a warning. |

```sh
vendor/bin/phil-dev fuzz webauthn-step-up-assertion --budget=60
```

Their seeds are in `tests/Fuzz/corpus/<target>`.
