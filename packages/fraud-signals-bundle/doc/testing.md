# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel nor a network: the configuration and every refusal of it, the
services in a compiled container, the cache store on an array pool with a recording lock store, the list files, the
command on a mock HTTP client, and the recipe. In the monorepo, Infection holds the package at 100 % of covered mutants.

The functional suite, under `tests/Functional`, boots a small application with FrameworkBundle, its cache and its lock
factory: the command downloads a list into the project, then the assessor reads it, counts in the cache and observes.

## Testing an application

Configure `store: memory` in the `test` environment, or clear the cache pool between tests, so that the velocity of one
test does not count in the next. Set the clock with `Symfony\Component\Clock\Clock::set()` to move through a window.
Write the list files of a test with `ListFiles::write()`, or point `file` at a fixture.
