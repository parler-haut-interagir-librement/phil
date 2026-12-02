# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the identifiers, the measures and
what each one refuses, the keyword matching — whole words, case, white space, quoting —, the strict reading of a filter,
the verdicts of a compiled viewer, the recipients of a notification and the number of reads they cost, expiry and
purging, and the in-memory store. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `filter-definition`, under `tests/Fuzz`, gives the filter reader and the matcher any JSON: a filter is
read within its bounds or refused with `InvalidUserBlock`, reads back the same, matches its own keywords, and judges any
text without an error of the regular expression engine. The benchmark `UserBlocksBench` measures a heavy viewer
compiled — 1 100 measures, 50 filters of 30 keywords —, 2 KB of text judged against those filters, a mention checked,
and a notification checked for 1 000 recipients.

## Testing code that reads measures

Build `UserBlocks` on an `InMemoryUserBlocksStore` with Symfony's `MockClock`, and move the clock to end a measure:

```php
$clock = new MockClock('2026-12-02 10:00:00');
$blocks = new UserBlocks(new InMemoryUserBlocksStore(), $clock);

$blocks->mute('ada', 'bob', new DateTimeImmutable('2026-12-02 11:00:00'));
self::assertFalse($blocks->notifies('ada', new Content('bob', 'hi')));

$clock->modify('+1 hour');
self::assertTrue($blocks->notifies('ada', new Content('bob', 'hi')));
```
