<!-- phil-dev source-sha256=c8b1a94f49daa437bd2f1ddac6319d7cefc2f22499b2c5cf9beb7af3e7580cab -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, tourne sans noyau, sans base de données et sans réseau : les identifiants,
ressources, rôles et raisons, les états, les transferts et leurs valeurs simples, les offres et leurs refus, les
réponses, les annulations, les vérifications refaites à l'acceptation, les transferts imposés, l'expiration, la durée et
ses bornes, les lectures et leurs bornes, l'export des données d'un membre, l'oubli d'un membre ou d'une ressource, les
événements, la règle par défaut, et le magasin et le registre des propriétaires en mémoire. Dans le monodépôt, Infection
tient le paquet à 100 % des mutants couverts.

Le banc `OwnershipTransfersBench` mesure les offres qui attendent un membre parmi mille, et une offre faite puis
acceptée.

## Tester du code qui transfère des ressources

Construisez `OwnershipTransfers` sur un `InMemoryOwnershipTransferStore` et un `InMemoryOwnerRegistry` avec la
`MockClock` de Symfony :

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
