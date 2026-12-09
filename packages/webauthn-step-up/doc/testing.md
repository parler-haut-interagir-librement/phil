# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a network nor a browser: a test authenticator in `tests/Support`
holds an ES256, an RS256 and an EdDSA key, writes them as COSE and as SPKI, and signs assertions as a browser and an
authenticator would. Each check of `confirm()` has a test that breaks it alone. In the monorepo, Infection holds the
package at 100 % of covered mutants.

## Fuzz targets

| Target | Reads |
|---|---|
| `webauthn-step-up-assertion` | Browser answers nobody wrote: an answer whose client data and authenticator data read, or `MalformedInput`, never another exception nor a warning. |
| `webauthn-step-up-cose` | Public keys nobody wrote, as COSE and as SPKI: a key of one of the three algorithms, or `MalformedInput`; no key verifies an empty signature. |

```sh
vendor/bin/phil-dev fuzz webauthn-step-up-assertion webauthn-step-up-cose --budget=60
```

Their seeds are in `tests/Fuzz/corpus/<target>`.
