# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the configuration and the wiring,
`ContentAccess` with its providers, the cache of grants, the viewer from tokens, the voter, the Twig functions in an
environment of their own, the HTTP responses, the command on temporary files, and the subscriptions on stubbed
repositories.

The functional suite, under `tests/Functional`, runs the bundle in an application of FrameworkBundle, SecurityBundle and
TwigBundle, with users in memory, a clock the tests move, an autoconfigured source of grants and provider of facts, and
two pages: a public article cached for everyone, a preview without its reserved part, a lesson opened by a fact, a
hidden content answered as a missing one, the grants read once per request.

The benchmark, `tests/Benchmark/ListPageBench.php`, decides a thousand contents for one member — public ones, ones for a
feature, ones opened by a fact — with the grants of a source of fifty read once for the page, as a catalogue does:

```sh
composer bench
```

In the monorepo, Infection holds the package at 100 % of covered mutants.
