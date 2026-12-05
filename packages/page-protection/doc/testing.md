# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network, on the in-memory store, journal and
inclusions. In the monorepo, Infection holds the package at 100 % of covered mutants.

The benchmark `PageProtectionBench` measures a page without protection, a protected page, and a page included by 255
others over 8 levels, 64 of them protected with a cascade.

## Testing code that protects

Build the services on `InMemoryProtectionStore`, `InMemoryJournal` and `InMemoryInclusions` with Symfony's `MockClock`,
and move the clock to cross an end:

```php
$clock = new MockClock('2026-12-01 10:00:00');
$protections = new Protections($store, new InMemoryJournal(), $levels, new InMemoryEntitlements(), $clock);
$protections->protect('page:1', Gesture::Edit, 'sysop', 'Edit war', Viewer::member('admin', ['admin']), new DateTimeImmutable('2026-12-02 10:00:00'));

$clock->modify('2026-12-02 10:00:00');
self::assertSame(1, $protections->purgeExpired());
```
