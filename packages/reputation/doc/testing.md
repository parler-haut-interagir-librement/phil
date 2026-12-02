# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the rules and their reader, the
ledger on the in-memory store with a frozen clock — caps, withdrawals, floors, days in a time zone, serial voting,
corrections —, the history, the forgetting of accounts and the trust levels metric. In the monorepo, Infection holds
the package at 100 % of covered mutants.

The fuzz target `reputation-rules`, under `tests/Fuzz`, gives the rules reader any JSON: it reads rules within their
bounds, or refuses them with `InvalidReputationRules`, never anything else. The benchmark `ReputationBench` measures a
recognition given, the standing and the history of a ledger of 2 000 entries, and rules read.

## Testing code that gives reputation

Build `Reputation` on an `InMemoryReputationStore` with Symfony's `MockClock`, and move the clock to start a new day:

```php
$clock = new MockClock('2026-12-01 10:00:00');
$reputation = new Reputation(ReputationRules::default(), new InMemoryReputationStore(), $clock);

$reputation->recognize('helpful', 'member-2', 'member-1', 'answer:1');
self::assertSame(11, $reputation->pointsOf('member-1'));
```
