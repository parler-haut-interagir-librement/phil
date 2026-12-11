# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database server or a network: the Doctrine store is tested
on SQLite in memory, against the same contract as the store in memory, and a store that loses every claim stands for
an order placed between the check and the count. The functional suite, under `tests/Functional`, boots a small
application — FrameworkBundle with a session and a translator, DoctrineBundle on SQLite and the bundle — and defines,
checks, redeems and releases codes, follows a link to the checkout, issues a next-order coupon and runs the command.
The sending through `phil/notifications-bundle` is tested on a bus that keeps its messages, the listener of
`phil/commerce-bundle` with the event alone, and the import on CSV files written by the tests.
In the monorepo, Infection holds the package at 100 % of covered mutants.

## Fuzz targets

| Target | What it checks |
|---|---|
| `coupons-code` | The reading of a typed code never fails, gives 4 to 32 uppercase letters and digits — the text without its spaces, tabs and hyphens, in uppercase — and reads its own groups back |
| `coupons-import` | The import of a CSV file refuses a file with `InvalidCoupon` only, never another failure, and the terms of every code it accepts read back as they were written |

The seeds are in `tests/Fuzz/corpus/<target>`.

```sh
composer fuzz -- coupons-code coupons-import
```

## Testing code that uses the bundle

Set `store: memory`: the offers, codes and uses stay in memory until the end of the process, and the reset of the
kernel between requests empties them. Give `Batches` a `Randomizer` on a seeded `Random\Engine\Mt19937` for codes that
are the same at each run.
