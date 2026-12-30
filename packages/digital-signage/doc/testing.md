# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a network: updates go through the `MockHub` of symfony/mercure, and
the rosters are those of phil/shifts. In the monorepo, Infection holds the package at 100 % of covered mutants.

The Stimulus controller and its decisions, kept in `assets/src/screen.js`, are tested under Node's test runner:

```sh
node --test --import ./tests/js/register.mjs tests/js/*.test.mjs
```

## The fuzz target

`digital-signage-frab` gives any input to both readers of `FrabReader`: each returns a programme or refuses the input
with `InvalidProgramme`, nothing else. Its corpus, a schedule in each form, is under `tests/Fuzz/corpus`.

```sh
composer fuzz -- digital-signage-frab
```
