# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the services over the memory store, the
Doctrine store on SQLite in memory, and the container built from the configuration. Both stores pass the same
contract. In the monorepo, Infection holds the package at 100 % of covered mutants.

`tests/Integration/` saves one page from two connections to MySQL and PostgreSQL, named by `PHIL_TEST_MYSQL_URL` and
`PHIL_TEST_POSTGRESQL_URL`; without them it is skipped. It also migrates the tables of the version before with their
rows: two identifiers that differ by case, accents or a final space are never mixed.

## The fuzz target

`tests/Fuzz/wiki-links.php` feeds any text to the reader of the `[[ ]]` links, the runs of inline HTML and the title
matcher: none throws but on a text longer than the longest content, each link and title found sits where it says, and
no more links are read than the bound.

```sh
composer fuzz -- wiki-links
```

## The benchmark

`tests/Benchmark/WikiBundleBench.php` measures the links of a page of 200 paragraphs, read at each save; its rendered
HTML with 200 links turned into anchors; and its text matched against 2,000 titles.

```sh
composer bench -- --group=wiki-bundle
```
