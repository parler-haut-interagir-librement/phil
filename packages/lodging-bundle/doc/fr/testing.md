<!-- phil-dev source-sha256=f8525a463c2635ab0e0e934242197ab33d6fc7dbdb61b5043f3c77365102cce4 -->
# Tests

## Les tests du bundle

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau et sans réseau : le domaine, le service `Lodging`, les deux
stockages, le module de vie privée et le bundle, le stockage Doctrine sur SQLite en mémoire. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

La suite d'intégration, sous `tests/Integration`, exécute le contrat du stockage sur MySQL 8.4 et PostgreSQL 17, avec
des invités distincts par la casse, la collation binaire sur MySQL et un enregistrement qui ne change rien dans la
transaction de l'application. Chaque test lit son serveur dans `PHIL_TEST_MYSQL_URL` ou `PHIL_TEST_POSTGRESQL_URL` et
est ignoré sans elle ; dans le monodépôt, `phil-dev services up` démarre les deux serveurs et `phil-dev services test`
exécute la suite contre eux.

`tests/Contract/LodgingStoreTestCase.php` est le contrat que respecte chaque stockage : étendez-le pour tester un
stockage à vous.

## Tester du code qui utilise Lodging

Utilisez le stockage `memory` et un inventaire à vous dans l'environnement de test :

```yaml
# config/packages/test/phil_lodging.yaml
phil_lodging:
    store: memory
    inventory: App\Tests\Lodging\FixedRooms
```

Hors d'un noyau, construisez le service sur `InMemoryLodgingStore`, `InMemoryRoomInventory` et une `MockClock` :

```php
use Phil\LodgingBundle\Application\Lodging;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryLodgingStore;
use Phil\LodgingBundle\Infrastructure\Memory\InMemoryRoomInventory;
use Symfony\Component\Clock\MockClock;

$clock = new MockClock('2027-06-01 10:00:00 UTC');
$lodging = new Lodging(new InMemoryLodgingStore(), new InMemoryRoomInventory(['summer-weekend' => $rooms]), $clock);
```

Un plan est le même pour la même graine, les mêmes séjours et les mêmes chambres : donnez une valeur fixe à
`Seed::fromString()`.
