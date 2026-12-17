# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

| Suite | What it covers |
|---|---|
| `tests/Unit` | The values, the entities, the list's chunks and cursor, the defaults of the ports, the claim links on `phil/access-links` in memory, the configuration. No kernel, database or network. |
| `tests/Functional` | Each journey through a kernel with the core, the catalogue, Security, Twig, the Live Components and Mailer on a null transport, on a SQLite file: the list and its filters, a product's page and its JSON-LD, the cart and its cookie, checkout to the processor and its idempotency, guest checkout and the claim, the claim through a queue that holds no personal data (environment `async`), the account and its voter, the component, the daily command. |
| `tests/Integration` | The Doctrine adapters on SQLite, and on MySQL and PostgreSQL when `PHIL_TEST_MYSQL_URL` and `PHIL_TEST_POSTGRESQL_URL` name them (`phil-dev services up`). |
| `tests/Browser` | The list, a product, the cart and checkout in a headless Chrome 375 pixels wide: no horizontal scroll, and axe-core on each page when the kit's browser suite installed it. |

The browser suite runs with `phpunit.browser.dist.xml` and needs a chromedriver that drives the installed Chrome; it
is skipped, with the reason, when no session starts.

In the monorepo, Infection holds the package at 100 % of covered mutants.
