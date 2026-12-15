# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks the rules of each text
and measurement, the limits of the lists, each gap on its own, the changes that replace and remove by id, the current
disruptions on both sides of their moments, the answers to a visitor's needs, the schema.org values, and each refusal
of the stored form with its place. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `accessibility-info-json`, in `tests/Fuzz`, reads any bytes as stored information and verifies that
they are refused with `InvalidAccessibilityInfo`, or read into information whose writing reads back to the same
writing, with the same gaps, and whose schema.org values name each offer once.

## Testing code that uses the information

Build the information with `AccessibilityInfo::of()`, or read it with `AccessibilityInfoJson::decode()`, and pass every
moment explicitly: no method reads the clock.
