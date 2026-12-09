<!-- phil-dev source-sha256=7243c6f4dc7a684ad8ff1fecb401b90c9510061e5ac13594efc5a00ddd229cf8 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau et sans réseau. Le magasin Doctrine tourne sur SQLite en
mémoire ; le test abstrait `EntitlementStoreContract` passe les mêmes cas sur le magasin en mémoire et sur celui de
Doctrine. Dans le monodépôt, Infection tient le paquet à 100 % des mutants couverts.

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

`InMemoryEntitlementStore` implémente `ResetInterface` : remettez-le à zéro entre les tests qui le partagent.
