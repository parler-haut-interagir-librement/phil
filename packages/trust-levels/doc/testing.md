# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the ladder and its reader, the
evaluation on the in-memory store with a frozen clock — climbs, margins, graces, floors and ceilings —, and the
pseudonyms. In the monorepo, Infection holds the package at 100 % of covered mutants.

The fuzz target `trust-ladder`, under `tests/Fuzz`, gives the ladder reader any JSON: it reads a ladder within its
bounds, or refuses it with `InvalidTrustLadder`, never anything else. The benchmark `TrustLevelsBench` measures a
privilege checked, a member evaluated, a pseudonym worn and a ladder read.

## Testing code that checks trust

Build `TrustLevels` on an `InMemoryTrustStore` with Symfony's `MockClock`, and move the clock to cross a grace:

```php
$clock = new MockClock('2026-12-01 10:00:00');
$trust = new TrustLevels(TrustLadder::default(), new InMemoryTrustStore(), $clock);

$trust->grant('member-1', 'leader', 'moderator-1', 'Test');
self::assertTrue($trust->allows('member-1', Privilege::HIDE_CONTENT));
```
