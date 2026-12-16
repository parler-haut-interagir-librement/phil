# Testing

## The bundle's tests

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

The unit suite, under `tests/Unit`, runs without a kernel or a network: the domain, the `Lodging` service, both stores,
the privacy module and the bundle, the Doctrine store on SQLite in memory. In the monorepo, Infection holds the
package at 100 % of covered mutants.

The integration suite, under `tests/Integration`, runs the contract of the store on MySQL 8.4 and PostgreSQL 17, with
guests apart by case, the binary collation on MySQL and a save that changes nothing inside the application's
transaction. Each test reads its server from `PHIL_TEST_MYSQL_URL` or `PHIL_TEST_POSTGRESQL_URL` and is skipped
without it; in the monorepo, `phil-dev services up` starts both servers and `phil-dev services test` runs the suite
against them.

`tests/Contract/LodgingStoreTestCase.php` is the contract every store keeps: extend it to test a store of your own.

## Testing code that uses Lodging

Use the `memory` store and an inventory of your own in the test environment:

```yaml
# config/packages/test/phil_lodging.yaml
phil_lodging:
    store: memory
    inventory: App\Tests\Lodging\FixedRooms
```

Outside a kernel, build the service on `InMemoryLodgingStore`, `InMemoryRoomInventory` and a `MockClock`:

```php
use Phil\LodgingBundle\Application\Lodging;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory;
use Symfony\Component\Clock\MockClock;

$clock = new MockClock('2027-06-01 10:00:00 UTC');
$lodging = new Lodging(new InMemoryLodgingStore(), new InMemoryRoomInventory(['summer-weekend' => $rooms]), $clock);
```

A plan is the same for the same seed, stays and rooms: give `Seed::fromString()` a fixed value.
