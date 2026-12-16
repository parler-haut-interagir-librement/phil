# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. Each text is read from Thursday,
November 12, 2026, 3:30 PM in Toronto, unless a test names another moment. In the monorepo, Infection holds the
package at 100 % of covered mutants.

The fuzz target `read`, in `tests/Fuzz`, reads any text in French and in English, leaning to the future and to the
past, and verifies that each is refused with its reason, or read into a period that ends after it starts, says its
question, and is stored and read back the same once confirmed.

## Testing code that reads dates

Pass the reference moment yourself in the `ReadingContext`: the library reads no clock, so a reading depends only on
the text and its context.
