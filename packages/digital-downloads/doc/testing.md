# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network. The Doctrine store runs on SQLite in memory;
the abstract `EntitlementStoreContract` runs the same cases on the store in memory and on the Doctrine one. In the
monorepo, Infection holds the package at 100 % of covered mutants.

## Testing code that sells and delivers

Build `Downloads` on `InMemoryEntitlementStore`, `InMemoryCatalog` and a `MockClock`, and give the same clock to the
`UriSigner`, so that a link expires when the clock moves:

```php
use Symfony\Component\Clock\MockClock;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\UriSigner;

$clock = new MockClock('2026-12-05 10:00:00');
$downloads = new Downloads(new InMemoryEntitlementStore(), new InMemoryCatalog([$product]), new UriSigner('secret', clock: $clock), $clock);

$right = $downloads->grant('A-1042', 'zoe@example.org', 'field-guide');
$link = $downloads->link($downloads->issuePage('zoe@example.org'), $right->id, 'book', 'pdf', 'https://shop.example/download');
$delivery = $downloads->deliver(Request::create($link));

$clock->modify('+15 minutes'); // the link has expired
```

`InMemoryEntitlementStore` implements `ResetInterface`: reset it between tests that share it.
