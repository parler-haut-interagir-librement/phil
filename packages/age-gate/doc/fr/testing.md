<!-- phil-dev source-sha256=79ce2644ca8328338fe4e1bd194f3abb92576b18e6916314a286eb9d9d2428d6 -->
<!-- phil-dev source-sha256=0 -->
# Tests

## Les tests du paquet

```sh
composer install
vendor/bin/phpunit --no-configuration tests
```

La suite unitaire, sous `tests/Unit`, s'exécute sans noyau, sans base de données et sans réseau. Dans le monodépôt,
Infection maintient le paquet à 100 % des mutants couverts.

La cible de fuzz `age-gate-signals`, dans `tests/Fuzz`, lit n'importe quels octets comme une réponse du visiteur, une
clé de tranche et un signal stocké, et vérifie que chacun est refusé par `InvalidAgeSignal` ou relu exactement comme
il a été écrit, et qu'une tranche offerte ne laisse jamais une barrière indéterminée.

## Tester du code derrière une barrière

Donnez à `AgeDeclarations` un `InMemoryAgeSignalStore` et une `Symfony\Component\Clock\MockClock` : les réponses et
leur moment sont alors ceux du test.
