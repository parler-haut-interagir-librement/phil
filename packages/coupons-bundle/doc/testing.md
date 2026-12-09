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
In the monorepo, Infection holds the package at 100 % of covered mutants.

## Fuzz target

| Target | What it checks |
|---|---|
| `coupons-code` | The reading of a typed code never fails, gives 4 to 32 uppercase letters and digits — the text without its spaces, tabs and hyphens, in uppercase — and reads its own groups back |

The seeds are in `tests/Fuzz/corpus/coupons-code`.

```sh
composer fuzz -- coupons-code
```

## Testing code that uses the bundle

Set `store: memory`: the offers, codes and uses stay in memory until the end of the process, and the reset of the
kernel between requests empties them. Give `Batches` a `Randomizer` on a seeded `Random\Engine\Mt19937` for codes that
are the same at each run.
