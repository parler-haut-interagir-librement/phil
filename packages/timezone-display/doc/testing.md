# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. Its expected texts are those of
the ICU data PHP is built with. In the monorepo, Infection holds the package at 100 % of covered mutants.

The arithmetic of the controllers — offsets, writing a time in a zone, the locale the browser knows — is in
`assets/src/zones.js`, tested under Node's test runner:

```sh
node --test tests/js
```

The fuzz target `timezone-display-reported`, in `tests/Fuzz`, reads any bytes as the zone a browser reports and
verifies that each is refused, or read and accepted under the very name sent, and written by the formatter without
another error.

## Testing code that shows times

Pass the instant and the zones to `LocalTimeFormatter` yourself: it reads no clock and no environment, so its output
depends only on them and on the locale.
