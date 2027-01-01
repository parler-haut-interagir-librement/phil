# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the model of a named rule and its
forms, the scopes and their registries, the facts of the providers, the rule book on a store in memory — revisions,
scopes, the rules compiled once per request, broken rules, events —, the voter, the commands on temporary files, the
configuration, the compiler pass and the attribute.

The functional suite, under `tests/Functional`, runs the bundle in an application of FrameworkBundle, DoctrineBundle on
SQLite in memory and SecurityBundle: the types of an attribute and of a tag in their scopes, the rules stored, revised
and removed through Doctrine, a save, a removal and an add refused on a stale revision, the pages of the store, the
events, the voter with an autoconfigured provider of facts, and the commands.

The integration suite, under `tests/Integration`, defines, revises, removes and defines again a rule on MySQL, MariaDB and
PostgreSQL, each read from its variable: `PHIL_TEST_MYSQL_URL`, `PHIL_TEST_MARIADB_URL`, `PHIL_TEST_POSTGRESQL_URL`.
Without the variable, the test is skipped.

The benchmark, `tests/Benchmark/NamedRuleBench.php`, decides a hundred courses for one person, each behind its own
named rule of prerequisites: once reading and compiling every rule, as the first page of a request does, then with the
rules compiled, as the rest of the request does.

```sh
composer bench
```

In the monorepo, Infection holds the package at 100 % of covered mutants.
