# Installation

```sh
composer require --dev phil/webauthn-fixtures
```

The package needs PHP 8.5 or later, with the `openssl` and `sodium` extensions. It belongs in `require-dev`: its keys
are made for tests, and nothing in it guards a secret.
