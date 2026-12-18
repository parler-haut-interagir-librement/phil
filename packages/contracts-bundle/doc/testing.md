# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the Doctrine repository is tested
on an in-memory SQLite database. The functional suite, under `tests/Functional`, boots an application with
FrameworkBundle, DoctrineBundle on SQLite and the bundle, then follows a contract from its draft to its certificate and
runs the daily command. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `contract-signing-token` reads any bytes as the token of a signing link: refused, or read back as 43
base64url characters. The fuzz target `contract-template-html` fills any value into any HTML body: the document holds
exactly the `<` of the body.
