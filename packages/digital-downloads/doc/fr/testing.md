<!-- phil-dev source-sha256=58c6633eee19cb41e4c1df9e09d46687f0fff5b5c6c838d1d9c470c132a5f5b9 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau et sans réseau. Le magasin Doctrine tourne sur SQLite en
mémoire ; les tests abstraits `EntitlementStoreContract` et `ClaimStoreContract` passent les mêmes cas sur les
magasins en mémoire et sur ceux de Doctrine. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

## Tester du code qui vend et livre

Construisez `Downloads` sur `InMemoryEntitlementStore`, `InMemoryCatalog` et une `MockClock`, et donnez la même horloge
à l'`UriSigner`, pour qu'un lien expire quand l'horloge avance :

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

`InMemoryEntitlementStore` et `InMemoryClaimStore` implémentent `ResetInterface` : remettez-les à zéro entre les tests
qui les partagent. Un don se teste de même, sur `InMemoryClaimStore` et la même horloge : `$clock->sleep(86_401)` fait
expirer son lien.
