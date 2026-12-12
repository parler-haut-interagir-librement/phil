# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the resolver is tested with the
`MockClock` of `symfony/clock`. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `landing-pages-json`, in `tests/Fuzz`, reads any bytes as a page and verifies that they are refused
with `InvalidLandingPage` alone, or read into a page that writes back as it reads and renders without a `<script>`
element, an event attribute or a script address.

## Testing code that uses a page

Keep the pages in an `InMemoryLandingPageStore`, give the resolver a `MockClock` set before, during and after the
schedule, and compare the `Resolution` and the `RenderedPage`.
