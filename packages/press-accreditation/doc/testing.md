# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network. It checks each decision a request
allows and refuses, the trails a stored request may hold, the appeal decided by another reviewer, the places of a
role, the badge numbers never given twice, the coverage kept after the purge, the purge on both sides of its day, and
each refusal of the stored form with its place. In the monorepo, Infection holds the package at 100 % of covered
mutants.

The fuzz target `press-desk-json`, in `tests/Fuzz`, reads any bytes as a stored desk and verifies that they are
refused with `InvalidAccreditation`, or read into a desk whose writing reads back to the same writing, whose badges are
each held once, and whose counts add up to its requests.

## Testing code that uses a desk

Build desks with `PressDesk::of()`, or read them with `PressDeskJson::decode()`, and pass every moment explicitly: no
method reads the clock.
