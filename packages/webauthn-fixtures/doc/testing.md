# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a network nor a browser. The writers are checked against the examples
of RFC 8949, Appendix A, and the edges of each header width; the authenticators against `phil/webauthn`, a
development requirement, which reads their keys and verifies their registrations and sign-ins as a relying party
would. In the monorepo, Infection holds the package at 100 % of covered mutants.
