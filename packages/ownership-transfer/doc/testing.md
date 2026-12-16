# Testing

## The package's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel, a database or a network: the identifiers, resources, roles
and reasons, the statuses, the transfers and their plain values, offers and their refusals, answers, cancellations,
the checks made again on acceptance, forced transfers, expiry, the lifetime and its bounds, the reads and their bounds,
the export of a member's data, forgetting a member or a resource, the events, the default policy, and the in-memory
store and owner registry. In the monorepo, Infection holds the package at 100 % of covered mutants.

The benchmark `OwnershipTransfersBench` measures the offers waiting for a member among a thousand, and an offer made
then accepted.

## Testing code that transfers resources

Build `OwnershipTransfers` on an `InMemoryOwnershipTransferStore` and an `InMemoryOwnerRegistry` with Symfony's
`MockClock`:

```php
$owners = new InMemoryOwnerRegistry();
$clock = new MockClock('2026-12-05 10:00:00');
$transfers = new OwnershipTransfers(new InMemoryOwnershipTransferStore(), $owners, $clock);

$group = new ResourceRef('group', '42');
$owners->own($group, 'ana');
$offer = $transfers->offer($group, 'ana', 'bob');

$clock->modify('+8 days');
self::assertNull($transfers->pendingFor($group));
```
