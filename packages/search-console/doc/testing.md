# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a network: Google's answers are given by Symfony's `MockHttpClient`,
from those of its documentation, and the host names are pinned, so that no test resolves one. A service account key is
made for the tests, and the signature of its assertions checked with its public key. In the monorepo, Infection holds
the package at 100 % of covered mutants.

## Fuzz target

| Target | Reads |
|---|---|
| `search-console-answers` | Answers nobody wrote, as the list of properties, a report by query and day and by hour, the list of sitemaps and an inspection: values or `UnreadableAnswer`, never another exception nor a warning; each row has a key for each dimension, and its counts are not negative. |

```sh
vendor/bin/phil-dev fuzz search-console-answers --budget=60
```

Its seeds are in `tests/Fuzz/corpus/search-console-answers`.
